<?php

declare(strict_types=1);

namespace App\Domains\Itens\UI\Controllers;

use App\Domains\Acessos\Application\Context\OrganizationContext;
use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Itens\Application\Actions\CreateItemUnitAction;
use App\Domains\Itens\Application\Actions\DeleteItemUnitAction;
use App\Domains\Itens\Application\Actions\UpdateItemUnitAction;
use App\Domains\Itens\Application\Data\CreateItemUnitData;
use App\Domains\Itens\Application\Data\ListItemsData;
use App\Domains\Itens\Application\Data\UpdateItemUnitData;
use App\Domains\Itens\Application\Queries\ListItemUnitsQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class ItemUnitController
{
    public function index(Request $request, OrganizationContext $context, ListItemUnitsQuery $list): JsonResponse|View
    {
        $accountId = $context->accountId();
        $node = AccessNode::tenant($accountId);
        Gate::authorize('account.item-units.list', $node);

        return ApiPage::respond([
            'units' => $list->execute($accountId, ListItemsData::fromInput($request->query())->perPage),
            'abilities' => [
                'create' => Gate::allows('account.item-units.create', $node),
                'update' => Gate::allows('account.item-units.update', $node),
                'delete' => Gate::allows('account.item-units.delete', $node),
            ],
        ]);
    }

    public function store(Request $request, OrganizationContext $context, CreateItemUnitAction $create): JsonResponse
    {
        $unit = $create->execute(
            CreateItemUnitData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );

        return response()->json(['unit' => ['value' => $unit->code, 'label' => $unit->name]]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdateItemUnitAction $update,
        int $id,
    ): JsonResponse {
        $update->execute(
            UpdateItemUnitData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );

        return response()->json([]);
    }

    public function delete(OrganizationContext $context, DeleteItemUnitAction $delete, int $id): JsonResponse
    {
        $delete->execute(AccessNode::tenant($context->accountId()), $id);

        return response()->json([]);
    }
}
