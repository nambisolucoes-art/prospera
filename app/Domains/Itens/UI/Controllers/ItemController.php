<?php

declare(strict_types=1);

namespace App\Domains\Itens\UI\Controllers;

use App\Domains\Acessos\Application\Context\EffectivePermissions;
use App\Domains\Acessos\Application\Context\OrganizationContext;
use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Itens\Application\Actions\ChangeItemStatusAction;
use App\Domains\Itens\Application\Actions\CreateItemAction;
use App\Domains\Itens\Application\Actions\UpdateItemAction;
use App\Domains\Itens\Application\Data\CreateItemData;
use App\Domains\Itens\Application\Data\ListItemsData;
use App\Domains\Itens\Application\Data\UpdateItemData;
use App\Domains\Itens\Application\Queries\FindCatalogItemQuery;
use App\Domains\Itens\Application\Queries\FindCompanyItemQuery;
use App\Domains\Itens\Application\Queries\ListCompanyItemsQuery;
use App\Domains\Itens\Application\Queries\ListItemFormOptionsQuery;
use App\Domains\Itens\Application\Queries\ListWorkspaceCompaniesQuery;
use App\Domains\Itens\Application\Queries\SearchCatalogItemsQuery;
use App\Domains\Itens\Application\Queries\ShowItemSettingsQuery;
use App\Domains\Organizacao\Application\Queries\Context\ListNavigableCompaniesQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class ItemController
{
    public function __construct(
        private ListItemFormOptionsQuery $formOptions,
        private FindCompanyItemQuery $findItem,
        private FindCatalogItemQuery $findCatalog,
        private ShowItemSettingsQuery $showSettings,
    ) {}

    public function index(
        Request $request,
        OrganizationContext $context,
        EffectivePermissions $permissions,
        ListWorkspaceCompaniesQuery $listCompanies,
        ListNavigableCompaniesQuery $navigableCompanies,
        ListCompanyItemsQuery $listItems,
    ): JsonResponse|View {
        if (! $request->expectsJson()) {
            return ApiPage::respond();
        }

        $listable = $permissions->nodesFor($request->user(), 'account.items.list');
        abort_if(! $listable->tenant && $listable->companies === [], 403);
        $companies = $listCompanies->execute($context, $request->user(), $listable);
        $filters = ListItemsData::fromInput($request->query());
        $accountId = $context->accountId();
        $abilities = [];

        foreach ($companies as $company) {
            $node = AccessNode::company($accountId, $company->id);
            $abilities[$company->code] = [
                'create' => Gate::allows('account.items.create', $node),
                'view' => Gate::allows('account.items.view', $node),
                'update' => Gate::allows('account.items.update', $node),
                'activate' => Gate::allows('account.items.activate', $node),
                'deactivate' => Gate::allows('account.items.deactivate', $node),
            ];
        }

        return ApiPage::respond([
            'companies' => array_values(array_map(fn ($item) => $item->toArray(), $companies)),
            'creatable' => array_map(
                fn ($item) => $item->toArray(),
                $navigableCompanies->execute($accountId, $permissions->nodesFor($request->user(), 'account.items.create')),
            ),
            'items' => $listItems->execute($accountId, array_keys($companies), $filters),
            'filters' => $filters,
            'abilities' => $abilities,
        ]);
    }

    public function create(OrganizationContext $context): JsonResponse
    {
        $node = $this->node($context);
        Gate::authorize('account.items.create', $node);

        return $this->json([
            ...$this->formOptions->execute($node),
            'can_edit_shared' => true,
            'can_activate' => false,
            'can_deactivate' => Gate::allows('account.items.deactivate', $node),
        ]);
    }

    public function edit(OrganizationContext $context, int $id): JsonResponse
    {
        $node = $this->node($context);
        Gate::authorize('account.items.update', $node);

        return $this->itemDetails($node, $id);
    }

    public function show(OrganizationContext $context, int $id): JsonResponse
    {
        $node = $this->node($context);
        Gate::authorize('account.items.view', $node);

        return $this->itemDetails($node, $id);
    }

    public function search(OrganizationContext $context, Request $request, SearchCatalogItemsQuery $searchCatalog): JsonResponse
    {
        $node = $this->node($context);
        Gate::authorize('account.items.create', $node);
        $search = $request->query('search');

        return $this->json(['matches' => is_string($search) && mb_strlen(trim($search)) >= 2
            ? $searchCatalog->execute($node, mb_substr(trim($search), 0, 120))
            : [],
        ]);
    }

    public function store(OrganizationContext $context, Request $request, CreateItemAction $create): JsonResponse
    {
        $company = $context->company();
        abort_if($company === null, 404);
        $create->execute(CreateItemData::fromInput($request->all()), $this->node($context), $company->code);
        ApiPage::toast('Item cadastrado.');

        return $this->json([]);
    }

    public function update(OrganizationContext $context, Request $request, UpdateItemAction $update, int $id): JsonResponse
    {
        $update->execute(UpdateItemData::fromInput($request->all()), $this->node($context), $id);
        ApiPage::toast('Item atualizado.');

        return $this->json([]);
    }

    public function activate(OrganizationContext $context, ChangeItemStatusAction $change, int $id): JsonResponse
    {
        $change->execute($this->node($context), $id, true);
        ApiPage::toast('Item ativado.');

        return $this->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangeItemStatusAction $change, int $id): JsonResponse
    {
        $change->execute($this->node($context), $id, false);
        ApiPage::toast('Item inativado.');

        return $this->json([]);
    }

    private function itemDetails(AccessNode $node, int $id): JsonResponse
    {
        $item = $this->findItem->execute($node, $id);
        $catalog = $this->findCatalog->execute($node->accountId, $item->catalog_item_id);

        return $this->json([
            ...$this->formOptions->execute($node),
            'item' => [...$this->showSettings->execute($item), ...$catalog->only(['description', 'unit'])],
            'can_edit_shared' => Gate::allows('account.items.update-shared', AccessNode::tenant($node->accountId)),
            'can_activate' => Gate::allows('account.items.activate', $node),
            'can_deactivate' => Gate::allows('account.items.deactivate', $node),
        ]);
    }

    private function node(OrganizationContext $context): AccessNode
    {
        $company = $context->company();
        abort_if($company === null, 404);

        return AccessNode::company($context->accountId(), $company->id);
    }

    /** @param array<string,mixed> $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data, headers: ['Cache-Control' => 'private, no-store']);
    }
}
