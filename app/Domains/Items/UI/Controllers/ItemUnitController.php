<?php

declare(strict_types=1);

namespace App\Domains\Items\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\CreateItemUnitAction;
use App\Domains\Items\Application\Actions\DeleteItemUnitAction;
use App\Domains\Items\Application\Actions\UpdateItemUnitAction;
use App\Domains\Items\Application\Data\CreateItemUnitData;
use App\Domains\Items\Application\Data\ListItemsData;
use App\Domains\Items\Application\Data\UpdateItemUnitData;
use App\Domains\Items\Application\Queries\ListItemUnitsQuery;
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

        ApiPage::toast('Unidade de medida cadastrada.');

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

        ApiPage::toast('Unidade de medida salva.');

        return response()->json([]);
    }

    public function delete(OrganizationContext $context, DeleteItemUnitAction $delete, int $id): JsonResponse
    {
        $delete->execute(AccessNode::tenant($context->accountId()), $id);

        ApiPage::toast('Unidade de medida excluída.');

        return response()->json([]);
    }
}
