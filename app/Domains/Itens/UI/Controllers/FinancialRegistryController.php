<?php

declare(strict_types=1);

namespace App\Domains\Itens\UI\Controllers;

use App\Domains\Acessos\Application\Context\EffectivePermissions;
use App\Domains\Acessos\Application\Context\OrganizationContext;
use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Itens\Application\Actions\CreateItemFinancialReferenceAction;
use App\Domains\Itens\Application\Actions\DeleteItemFinancialReferenceAction;
use App\Domains\Itens\Application\Actions\UpdateItemFinancialReferenceAction;
use App\Domains\Itens\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Itens\Application\Data\UpdateItemFinancialReferenceData;
use App\Domains\Itens\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Itens\Application\Queries\ListFinancialBranchQuery;
use App\Domains\Itens\Application\Queries\ListWorkspaceCompaniesQuery;
use App\Domains\Itens\Domain\Enums\FinancialReferenceKind;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialRegistryController
{
    public function index(
        Request $request,
        OrganizationContext $context,
        EffectivePermissions $permissions,
        ListWorkspaceCompaniesQuery $companies,
        string $registry,
    ): JsonResponse|View {
        $nodes = $permissions->nodesFor($request->user(), 'account.financial-registry.list');
        abort_if(! $nodes->tenant && $nodes->companies === [], 403);
        $available = $companies->execute($context, $request->user(), $nodes);

        return ApiPage::respond([
            'kind' => $registry,
            'companies' => array_values(array_map(function ($company) use ($context): array {
                $node = AccessNode::company($context->accountId(), $company->id);

                return $company->toArray() + [
                    'create' => Gate::allows('account.financial-registry.create', $node),
                    'update' => Gate::allows('account.financial-registry.update', $node),
                    'delete' => Gate::allows('account.financial-registry.delete', $node),
                ];
            }, $available)),
        ]);
    }

    public function branch(
        Request $request,
        OrganizationContext $context,
        ListFinancialBranchQuery $list,
        FindFinancialReferenceQuery $find,
        string $registry,
    ): JsonResponse {
        $node = $this->node($context);
        Gate::authorize('account.financial-registry.list', $node);
        $kind = FinancialReferenceKind::from($registry);
        $parent = $request->integer('parent') ?: null;

        if ($parent !== null) {
            $find->execute($node, $kind, $parent);
        }

        $page = $list->execute($node, $kind, $parent, max(1, $request->integer('page', 1)));

        return response()->json($page, headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(
        Request $request,
        OrganizationContext $context,
        CreateItemFinancialReferenceAction $create,
        string $registry,
    ): JsonResponse {
        $create->execute(
            CreateItemFinancialReferenceData::fromInput($request->all()),
            $this->node($context),
            FinancialReferenceKind::from($registry),
        );

        return response()->json([]);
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
            $this->node($context),
            FinancialReferenceKind::from($registry),
            $id,
        );

        return response()->json([]);
    }

    public function delete(
        OrganizationContext $context,
        DeleteItemFinancialReferenceAction $delete,
        int $id,
        string $registry,
    ): JsonResponse {
        $delete->execute($this->node($context), FinancialReferenceKind::from($registry), $id);

        return response()->json([]);
    }

    private function node(OrganizationContext $context): AccessNode
    {
        $company = $context->company();
        abort_if($company === null, 404);

        return AccessNode::company($context->accountId(), $company->id);
    }
}
