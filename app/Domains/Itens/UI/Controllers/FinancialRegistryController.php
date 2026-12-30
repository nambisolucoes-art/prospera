<?php

declare(strict_types=1);

namespace App\Domains\Itens\UI\Controllers;

use App\Domains\Acessos\Application\Context\OrganizationContext;
use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Itens\Application\Actions\CreateItemFinancialReferenceAction;
use App\Domains\Itens\Application\Actions\DeleteItemFinancialReferenceAction;
use App\Domains\Itens\Application\Actions\UpdateItemFinancialReferenceAction;
use App\Domains\Itens\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Itens\Application\Data\UpdateItemFinancialReferenceData;
use App\Domains\Itens\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Itens\Application\Queries\ListFinancialBranchQuery;
use App\Domains\Itens\Domain\Enums\FinancialReferenceKind;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialRegistryController
{
    public function index(OrganizationContext $context, string $registry): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-registry.list', $node);

        return ApiPage::respond([
            'kind' => $registry,
            'abilities' => [
                'create' => Gate::allows('account.financial-registry.create', $node),
                'update' => Gate::allows('account.financial-registry.update', $node),
                'delete' => Gate::allows('account.financial-registry.delete', $node),
            ],
        ]);
    }

    public function branch(
        Request $request,
        OrganizationContext $context,
        ListFinancialBranchQuery $list,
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

        $page = $list->execute($node, $kind, $parent, max(1, $request->integer('page', 1)));

        return response()->json($page, headers: ['Cache-Control' => 'private, no-store']);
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

        return response()->json(['reference' => $reference->only(['id', 'name', 'kind'])]);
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

        return response()->json([]);
    }

    public function delete(
        OrganizationContext $context,
        DeleteItemFinancialReferenceAction $delete,
        int $id,
        string $registry,
    ): JsonResponse {
        $delete->execute(AccessNode::tenant($context->accountId()), FinancialReferenceKind::from($registry), $id);

        return response()->json([]);
    }
}
