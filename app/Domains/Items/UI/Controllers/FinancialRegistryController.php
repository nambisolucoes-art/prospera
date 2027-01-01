<?php

declare(strict_types=1);

namespace App\Domains\Items\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\CreateItemFinancialReferenceAction;
use App\Domains\Items\Application\Actions\DeleteItemFinancialReferenceAction;
use App\Domains\Items\Application\Actions\ExportFinancialRegistryAction;
use App\Domains\Items\Application\Actions\UpdateItemFinancialReferenceAction;
use App\Domains\Items\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Items\Application\Data\UpdateItemFinancialReferenceData;
use App\Domains\Items\Application\Queries\CountSubtreeClassificationsQuery;
use App\Domains\Items\Application\Queries\FinancialChildCodeExistsQuery;
use App\Domains\Items\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Items\Application\Queries\ListFinancialBranchQuery;
use App\Domains\Items\Application\Queries\ListFinancialParentOptionsQuery;
use App\Domains\Items\Application\Queries\ListFinancialSearchAncestorsQuery;
use App\Domains\Items\Application\Queries\NextFinancialReferenceCodeQuery;
use App\Domains\Items\Application\Reports\FinancialRegistryCsv;
use App\Domains\Items\Application\Reports\FinancialRegistryPdf;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use App\Domains\Platform\Domain\Enums\AccountInspectionMode;
use App\Domains\Platform\Infrastructure\Session\AccountInspectionSession;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialRegistryController
{
    public function index(
        Request $request,
        OrganizationContext $context,
        FindFinancialReferenceQuery $find,
        string $registry,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-registry.list', $node);
        $entry = null;
        if ($request->has('editar')) {
            Gate::authorize('account.financial-registry.update', $node);
            abort_if(
                AccountInspectionSession::current($request->session())?->mode === AccountInspectionMode::ReadOnly,
                403,
            );
            $id = filter_var($request->query('editar'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($id === false, 404);
            $kind = FinancialReferenceKind::from($registry);
            $record = $find->execute($node, $kind, $id);
            $parent = $record->parent_id === null ? null : $find->execute($node, $kind, $record->parent_id);
            $entry = [
                ...$record->only([
                    'id', 'name', 'code', 'analytical', 'protected_root', 'active', 'nature',
                    'result_classification', 'transitory', 'pass_through', 'parent_id',
                ]),
                'parent_name' => $parent?->getAttribute('name'),
                'parent_code' => $parent?->code,
                'parent_nature' => $parent?->nature,
                'parent_result_classification' => $parent?->result_classification,
            ];
        }

        return ApiPage::respond([
            'kind' => $registry,
            'edit_entry' => $entry,
            'abilities' => [
                'create' => Gate::allows('account.financial-registry.create', $node),
                'update' => Gate::allows('account.financial-registry.update', $node),
                'delete' => Gate::allows('account.financial-registry.delete', $node),
                'activate' => Gate::allows('account.financial-registry.activate', $node),
                'deactivate' => Gate::allows('account.financial-registry.deactivate', $node),
            ],
        ]);
    }

    public function branch(
        Request $request,
        OrganizationContext $context,
        ListFinancialBranchQuery $list,
        ListFinancialSearchAncestorsQuery $ancestors,
        FindFinancialReferenceQuery $find,
        string $registry,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-registry.list', $node);
        $kind = FinancialReferenceKind::from($registry);
        $parent = $request->integer('parent') ?: null;

        if ($parent !== null) {
            $find->execute($node, $kind, $parent);
        }

        $term = $request->query('search');
        $search = is_string($term) ? mb_substr(trim($term), 0, 120) : '';
        $page = $list->execute($node, $kind, $parent, max(1, $request->integer('page', 1)), $search);

        $payload = $page->toArray();
        if ($search !== '') {
            $payload['ancestors'] = $ancestors->execute($node, $kind, $page->items());
        }

        return response()->json($payload, headers: ['Cache-Control' => 'private, no-store']);
    }

    public function export(
        Request $request,
        OrganizationContext $context,
        ExportFinancialRegistryAction $export,
        FinancialRegistryCsv $csv,
        FinancialRegistryPdf $pdf,
        ReportIdentityQuery $identity,
        string $format,
        string $registry,
    ): Response {
        $node = AccessNode::tenant($context->accountId());
        $kind = FinancialReferenceKind::from($registry);
        $term = $request->query('search');
        $search = is_string($term) ? mb_substr(trim($term), 0, 120) : '';
        $rows = $export->execute($node, $kind, $search);

        $content = $format === 'csv'
            ? $csv->render($kind, $rows)
            : $pdf->render(
                $kind,
                $rows,
                $identity->execute($node->accountId),
                (string) $request->user()?->name,
                $search,
            );
        $name = $kind === FinancialReferenceKind::Plan ? 'plano-de-contas' : 'centros-de-custo';

        return response($content, headers: [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/pdf',
            // O PDF abre no leitor do navegador, de onde a pessoa imprime ou baixa.
            'Content-Disposition' => ($format === 'csv' ? 'attachment' : 'inline').'; filename="'.$name.'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function create(
        Request $request,
        OrganizationContext $context,
        FindFinancialReferenceQuery $find,
        ListFinancialParentOptionsQuery $list,
        NextFinancialReferenceCodeQuery $nextCode,
        string $registry,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-registry.create', $node);
        $kind = FinancialReferenceKind::from($registry);
        $parentId = $request->integer('parent');
        $parent = $parentId > 0 ? $find->execute($node, $kind, $parentId) : null;

        return response()->json([
            'parents' => $parent === null ? $list->execute($node, $kind) : [],
            'suggested_code' => $parent === null ? null : $nextCode->execute($node->accountId, $kind, $parent),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function childCode(
        OrganizationContext $context,
        FindFinancialReferenceQuery $find,
        FinancialChildCodeExistsQuery $exists,
        int $id,
        string $segment,
        string $registry,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-registry.create', $node);
        $parent = $find->execute($node, FinancialReferenceKind::from($registry), $id);

        return response()->json(['exists' => $exists->execute($parent, $segment)],
            headers: ['Cache-Control' => 'private, no-store']);
    }

    public function edit(
        OrganizationContext $context,
        FindFinancialReferenceQuery $find,
        ListFinancialParentOptionsQuery $list,
        CountSubtreeClassificationsQuery $countClassifications,
        int $id,
        string $registry,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-registry.update', $node);
        $kind = FinancialReferenceKind::from($registry);
        $record = $find->execute($node, $kind, $id);

        return response()->json([
            'parents' => $list->execute($node, $kind, $record),
            'subtree_classifications' => $kind === FinancialReferenceKind::Plan && ! $record->analytical
                ? $countClassifications->execute($record) : [],
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(
        Request $request,
        OrganizationContext $context,
        CreateItemFinancialReferenceAction $create,
        string $registry,
    ): JsonResponse {
        $reference = $create->execute(
            CreateItemFinancialReferenceData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            FinancialReferenceKind::from($registry),
        );

        ApiPage::toast($this->name($registry).' cadastrado.');

        return response()->json([
            'reference' => $reference->only(['id', 'name', 'kind', 'code', 'result_classification', 'active']),
        ]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdateItemFinancialReferenceAction $update,
        int $id,
        string $registry,
    ): JsonResponse {
        $update->execute(
            UpdateItemFinancialReferenceData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            FinancialReferenceKind::from($registry),
            $id,
        );

        ApiPage::toast($this->name($registry).' salvo.');

        return response()->json([]);
    }

    public function delete(
        OrganizationContext $context,
        DeleteItemFinancialReferenceAction $delete,
        int $id,
        string $registry,
    ): JsonResponse {
        $delete->execute(AccessNode::tenant($context->accountId()), FinancialReferenceKind::from($registry), $id);

        ApiPage::toast($this->name($registry).' excluído.');

        return response()->json([]);
    }

    private function name(string $registry): string
    {
        return FinancialReferenceKind::from($registry) === FinancialReferenceKind::Plan ? 'Plano de contas' : 'Centro de custos';
    }
}
