<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\CorporateCards\ChangeCorporateCardStatusAction;
use App\Domains\Finance\Application\Actions\CorporateCards\CreateCorporateCardAction;
use App\Domains\Finance\Application\Actions\CorporateCards\UpdateCorporateCardAction;
use App\Domains\Finance\Application\Data\CorporateCards\CreateCorporateCardData;
use App\Domains\Finance\Application\Data\CorporateCards\UpdateCorporateCardData;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Application\Queries\CorporateCards\ListCorporateCardsQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchCounterpartiesQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchEntryItemsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class CorporateCardController
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function index(Request $request, OrganizationContext $context, ListCorporateCardsQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.corporate-cards.list', $node);
        $finance = $this->findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $filters = ListCatalogData::fromInput($request->query());
        $abilities = [
            'create' => Gate::allows('account.corporate-cards.create', $node),
            'update' => Gate::allows('account.corporate-cards.update', $node),
            'activate' => Gate::allows('account.corporate-cards.activate', $node),
            'deactivate' => Gate::allows('account.corporate-cards.deactivate', $node),
            'delete' => false,
        ];

        return ApiPage::respond([
            'pending' => false, 'rows' => $list->execute($finance, $filters), 'filters' => $filters->filters(),
            'abilities' => $abilities, 'options' => $abilities['create'] || $abilities['update'] ? $list->options($finance) : null,
        ]);
    }

    public function suppliers(Request $request, OrganizationContext $context, SearchCounterpartiesQuery $search): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        if (! Gate::allows('account.corporate-cards.update', $node)) {
            Gate::authorize('account.corporate-cards.create', $node);
        }

        return response()->json($search->execute(
            $this->findContext->require($node->accountId),
            EntryDirection::Payable,
            mb_substr((string) $request->query('q', ''), 0, 120),
            min(1000, max(1, $request->integer('page', 1))),
            false,
        ));
    }

    /** Itens do cadastro comum, habilitados para despesa. */
    public function items(Request $request, OrganizationContext $context, SearchEntryItemsQuery $search): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        if (! Gate::allows('account.corporate-cards.update', $node)) {
            Gate::authorize('account.corporate-cards.create', $node);
        }

        return response()->json($search->execute(
            $node->accountId,
            EntryDirection::Payable,
            mb_substr((string) $request->query('q', ''), 0, 120),
            min(1000, max(1, $request->integer('page', 1))),
        ));
    }

    public function store(Request $request, OrganizationContext $context, CreateCorporateCardAction $create): JsonResponse
    {
        $create->execute(CreateCorporateCardData::fromInput($request->all()), AccessNode::tenant($context->accountId()));

        ApiPage::toast('Cartão cadastrado.');

        return response()->json([]);
    }

    public function update(Request $request, OrganizationContext $context, UpdateCorporateCardAction $update, int $id): JsonResponse
    {
        $update->execute(UpdateCorporateCardData::fromInput($request->all()), AccessNode::tenant($context->accountId()), $id);

        ApiPage::toast('Cartão salvo.');

        return response()->json([]);
    }

    public function activate(OrganizationContext $context, ChangeCorporateCardStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: true);

        ApiPage::toast('Cartão ativado.');

        return response()->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangeCorporateCardStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: false);

        ApiPage::toast('Cartão inativado.');

        return response()->json([]);
    }
}
