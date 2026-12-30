<?php

declare(strict_types=1);

namespace App\Domains\Items\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\ChangeItemStatusAction;
use App\Domains\Items\Application\Actions\CreateItemAction;
use App\Domains\Items\Application\Actions\UpdateItemAction;
use App\Domains\Items\Application\Data\CreateItemData;
use App\Domains\Items\Application\Data\ListItemsData;
use App\Domains\Items\Application\Data\UpdateItemData;
use App\Domains\Items\Application\Queries\FindItemQuery;
use App\Domains\Items\Application\Queries\ListItemFormOptionsQuery;
use App\Domains\Items\Application\Queries\ListItemsQuery;
use App\Domains\Items\Application\Queries\ShowItemSettingsQuery;
use App\Domains\Platform\Domain\Enums\AccountInspectionMode;
use App\Domains\Platform\Infrastructure\Session\AccountInspectionSession;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class ItemController
{
    public function __construct(
        private ListItemFormOptionsQuery $formOptions,
        private FindItemQuery $findItem,
        private ShowItemSettingsQuery $showSettings,
    ) {}

    public function index(Request $request, OrganizationContext $context, ListItemsQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.items.list', $node);
        if (! $request->expectsJson()) {
            return ApiPage::respond();
        }

        $filters = ListItemsData::fromInput($request->query());

        return ApiPage::respond([
            'items' => $list->execute($node->accountId, $filters),
            'filters' => $filters,
            'abilities' => [
                'create' => Gate::allows('account.items.create', $node),
                'view' => Gate::allows('account.items.view', $node),
                'update' => Gate::allows('account.items.update', $node),
                'activate' => Gate::allows('account.items.activate', $node),
                'deactivate' => Gate::allows('account.items.deactivate', $node),
            ],
        ]);
    }

    public function create(Request $request, OrganizationContext $context): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.items.create', $node);
        abort_if(AccountInspectionSession::current($request->session())?->mode === AccountInspectionMode::ReadOnly, 403);

        return $this->json([
            ...$this->formOptions->execute($node),
            'can_activate' => false,
            'can_create_unit' => Gate::allows('account.item-units.create', $node),
            'can_create_financial_reference' => Gate::allows('account.financial-registry.create', $node),
            'can_deactivate' => Gate::allows('account.items.deactivate', $node),
        ]);
    }

    public function edit(OrganizationContext $context, int $id): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.items.update', $node);

        return $this->itemDetails($node, $id, readOnly: false);
    }

    public function show(OrganizationContext $context, int $id): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.items.view', $node);

        return $this->itemDetails($node, $id, readOnly: true);
    }

    public function store(OrganizationContext $context, Request $request, CreateItemAction $create): JsonResponse
    {
        $create->execute(
            CreateItemData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );
        ApiPage::toast('Item cadastrado.');

        return $this->json([]);
    }

    public function update(OrganizationContext $context, Request $request, UpdateItemAction $update, int $id): JsonResponse
    {
        $update->execute(
            UpdateItemData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );
        ApiPage::toast('Item atualizado.');

        return $this->json([]);
    }

    public function activate(OrganizationContext $context, ChangeItemStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, true);
        ApiPage::toast('Item ativado.');

        return $this->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangeItemStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, false);
        ApiPage::toast('Item inativado.');

        return $this->json([]);
    }

    private function itemDetails(AccessNode $node, int $id, bool $readOnly): JsonResponse
    {
        $item = $this->findItem->execute($node->accountId, $id);

        return $this->json([
            ...$this->formOptions->execute($node),
            'read_only' => $readOnly,
            'can_create_unit' => ! $readOnly && Gate::allows('account.item-units.create', $node),
            'can_create_financial_reference' => ! $readOnly && Gate::allows('account.financial-registry.create', $node),
            'item' => $this->showSettings->execute($item),
            'can_activate' => Gate::allows('account.items.activate', $node),
            'can_deactivate' => Gate::allows('account.items.deactivate', $node),
        ]);
    }

    /** @param array<string,mixed> $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data, headers: ['Cache-Control' => 'private, no-store']);
    }
}
