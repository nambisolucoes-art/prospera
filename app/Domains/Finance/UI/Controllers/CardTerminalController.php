<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Cards\ChangeCardTerminalStatusAction;
use App\Domains\Finance\Application\Actions\Cards\ChangeSettlementAccountAction;
use App\Domains\Finance\Application\Actions\Cards\CreateCardTerminalAction;
use App\Domains\Finance\Application\Actions\Cards\UpdateCardTerminalAction;
use App\Domains\Finance\Application\Data\Cards\ChangeSettlementAccountData;
use App\Domains\Finance\Application\Data\Cards\CreateCardTerminalData;
use App\Domains\Finance\Application\Data\Cards\UpdateCardTerminalData;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Application\Queries\Cards\CardTerminalRequirementsQuery;
use App\Domains\Finance\Application\Queries\Cards\ListCardTerminalsQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchCounterpartiesQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class CardTerminalController
{
    public function __construct(private FindFinanceContextQuery $findContext, private CardTerminalRequirementsQuery $requirements) {}

    public function index(Request $request, OrganizationContext $context, ListCardTerminalsQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-terminals.list', $node);
        $finance = $this->findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $filters = ListCatalogData::fromInput($request->query());
        $abilities = [
            'create' => Gate::allows('account.card-terminals.create', $node),
            'update' => Gate::allows('account.card-terminals.update', $node),
            'activate' => Gate::allows('account.card-terminals.activate', $node),
            'deactivate' => Gate::allows('account.card-terminals.deactivate', $node),
            'delete' => false,
        ];
        $detailed = $abilities['update'] || Gate::allows('account.card-terminals.view', $node);

        return ApiPage::respond([
            'pending' => false,
            'rows' => $list->execute($finance, $filters, $detailed),
            'filters' => $filters->filters(), 'abilities' => $abilities, 'detailed' => $detailed,
            'options' => $abilities['create'] || $abilities['update'] ? $list->options($finance) : null,
        ]);
    }

    public function suppliers(Request $request, OrganizationContext $context, SearchCounterpartiesQuery $search): JsonResponse
    {
        $node = $this->editor($context);

        return response()->json($search->execute(
            $this->findContext->require($node->accountId),
            EntryDirection::Payable,
            mb_substr((string) $request->query('q', ''), 0, 120),
            min(1000, max(1, $request->integer('page', 1))),
            false,
        ));
    }

    public function store(Request $request, OrganizationContext $context, CreateCardTerminalAction $create): JsonResponse
    {
        $create->execute(CreateCardTerminalData::fromInput($request->all(), $this->requirements->execute($context->accountId())), AccessNode::tenant($context->accountId()));

        ApiPage::toast('Maquineta cadastrada.');

        return response()->json([]);
    }

    public function update(Request $request, OrganizationContext $context, UpdateCardTerminalAction $update, int $id): JsonResponse
    {
        $update->execute(UpdateCardTerminalData::fromInput($request->all(), $this->requirements->execute($context->accountId())), AccessNode::tenant($context->accountId()), $id);

        ApiPage::toast('Maquineta salva.');

        return response()->json([]);
    }

    public function settlement(Request $request, OrganizationContext $context, ChangeSettlementAccountAction $change, int $id): JsonResponse
    {
        $saved = $change->execute(
            ChangeSettlementAccountData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );
        ApiPage::toast('Conta de depósito alterada.');

        return response()->json($saved);
    }

    public function activate(OrganizationContext $context, ChangeCardTerminalStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: true);

        ApiPage::toast('Maquineta ativada.');

        return response()->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangeCardTerminalStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: false);

        ApiPage::toast('Maquineta inativada.');

        return response()->json([]);
    }

    private function editor(OrganizationContext $context): AccessNode
    {
        $node = AccessNode::tenant($context->accountId());
        if (! Gate::allows('account.card-terminals.update', $node)) {
            Gate::authorize('account.card-terminals.create', $node);
        }

        return $node;
    }
}
