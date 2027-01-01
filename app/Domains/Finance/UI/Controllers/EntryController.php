<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Actions\Entries\CancelEntryAction;
use App\Domains\Finance\Application\Actions\Entries\CreateCounterpartyAction;
use App\Domains\Finance\Application\Actions\Entries\CreateEntryAction;
use App\Domains\Finance\Application\Actions\Entries\RescheduleInstallmentAction;
use App\Domains\Finance\Application\Actions\Entries\UndoRescheduleAction;
use App\Domains\Finance\Application\Actions\Entries\UpdateEntryAction;
use App\Domains\Finance\Application\Actions\Settlements\CreateRefundAction;
use App\Domains\Finance\Application\Actions\Settlements\CreateSettlementAction;
use App\Domains\Finance\Application\Actions\Settlements\ReverseRefundAction;
use App\Domains\Finance\Application\Actions\Settlements\ReverseSettlementAction;
use App\Domains\Finance\Application\Data\Entries\CancelEntryData;
use App\Domains\Finance\Application\Data\Entries\CreateEntryData;
use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Application\Data\Entries\RescheduleInstallmentData;
use App\Domains\Finance\Application\Data\Entries\UndoRescheduleData;
use App\Domains\Finance\Application\Data\Entries\UpdateEntryData;
use App\Domains\Finance\Application\Data\Settlements\CreateRefundData;
use App\Domains\Finance\Application\Data\Settlements\CreateSettlementData;
use App\Domains\Finance\Application\Data\Settlements\ReverseSettlementData;
use App\Domains\Finance\Application\Queries\CorporateCards\ListPayableBillsQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryDetailsQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryFormOptionsQuery;
use App\Domains\Finance\Application\Queries\Entries\ListEntriesQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchCounterpartiesQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchEntryItemsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Contas a receber e contas a pagar: a mesma tela, com o lado definido pela rota. */
final readonly class EntryController
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
    ) {}

    public function index(Request $request, OrganizationContext $context, ListEntriesQuery $list, EntryFormOptionsQuery $options, ListPayableBillsQuery $bills, string $direction): JsonResponse|View
    {
        $side = EntryDirection::from($direction);
        $node = AccessNode::tenant($context->accountId());
        $this->authorize->execute($side, 'list', $node);
        $finance = $this->findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true, 'direction' => $side->value]);
        }
        $filters = ListEntriesData::fromInput($request->query());
        $abilities = $this->authorize->abilities($side, $node);
        $billing = $side === EntryDirection::Payable && Gate::allows('account.card-bills.list', $node);

        return ApiPage::respond([
            'pending' => false, 'direction' => $side->value, ...$list->execute($finance, $side, $filters),
            'filters' => $filters->filters(), 'options' => $options->execute($finance, $side),
            'abilities' => $abilities,
            // Nulo para quem não vê Cartões a pagar.
            'card_bills' => ! $billing ? null : ($filters->bills
                ? $bills->execute($finance, $filters, Gate::allows('account.financial-balances.view', $node)) : ['rows' => [], 'count' => 0, 'total' => null]),
            'charge' => $side === EntryDirection::Payable && $abilities['create'] ? $this->cardCharge($finance, $request->integer('encargo')) : null,
            'focus' => DB::table('financial_installments')->where('company_id', $finance->companyId)
                ->where('direction', $side->value)->where('id', $request->integer('parcela'))
                ->first(['entry_id', 'id as installment_id']),
        ]);
    }

    /** @return array<string,mixed>|null Encargo do cartão: a ficha comum, com emissor e cartão já escolhidos */
    private function cardCharge(FinanceContext $finance, int $cardId): ?array
    {
        $card = $cardId === 0 ? null : DB::table('corporate_cards as card')->join('suppliers', 'suppliers.id', '=', 'card.supplier_id')
            ->join('people', 'people.id', '=', 'suppliers.person_id')->where('card.company_id', $finance->companyId)
            ->where('card.active', true)->where('suppliers.active', true)->where('card.id', $cardId)
            ->first(['card.id', 'suppliers.id as supplier_id', 'people.name', 'people.document']);

        return $card === null ? null : [
            'card_id' => (string) $card->id,
            'counterparty' => ['value' => (string) $card->supplier_id, 'label' => $card->name, 'document' => $card->document],
        ];
    }

    public function show(OrganizationContext $context, EntryDetailsQuery $details, int $id, string $direction): JsonResponse
    {
        $side = EntryDirection::from($direction);
        $node = AccessNode::tenant($context->accountId());
        $this->authorize->execute($side, 'view', $node);

        return response()->json($details->execute($this->findContext->require($node->accountId), $side, $id));
    }

    public function counterparties(Request $request, OrganizationContext $context, SearchCounterpartiesQuery $search, string $direction): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        $finance = $this->findContext->require($node->accountId);
        $side = EntryDirection::from($direction);
        $this->authorizeEditing($side, $node);

        return response()->json(['options' => $search->execute(
            $finance,
            $side,
            (string) $request->query('q', ''),
            $this->authorize->abilities($side, $node)['list'],
        )]);
    }

    public function counterparty(Request $request, OrganizationContext $context, CreateCounterpartyAction $create, string $direction): JsonResponse
    {
        return response()->json(['option' => $create->execute(
            $request->only(['document', 'name']),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
        )]);
    }

    public function items(Request $request, OrganizationContext $context, SearchEntryItemsQuery $search, string $direction): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        $side = EntryDirection::from($direction);
        $this->authorizeEditing($side, $node);

        return response()->json(['options' => $search->execute($node->accountId, $side, (string) $request->query('q', ''))]);
    }

    /** Documento já lançado para a mesma contraparte: avisa, sem impedir. */
    public function duplicates(Request $request, OrganizationContext $context, string $direction): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        $side = EntryDirection::from($direction);
        $this->authorizeEditing($side, $node);
        $values = $request->validate([
            'counterparty' => ['required', 'integer'], 'document' => ['required', 'string', 'max:60'],
            'except' => ['nullable', 'integer'],
        ]);
        $finance = $this->findContext->require($node->accountId);

        return response()->json(['numbers' => DB::table('financial_entries')->where('company_id', $finance->companyId)
            ->where('direction', $side->value)->where($side->counterpartyColumn(), (int) $values['counterparty'])
            ->where('document_number', trim($values['document']))->whereNull('canceled_at')
            ->where('id', '<>', (int) ($values['except'] ?? 0))->orderBy('number')->limit(5)->pluck('number')->all()]);
    }

    public function store(Request $request, OrganizationContext $context, CreateEntryAction $create, string $direction): JsonResponse
    {
        $side = EntryDirection::from($direction);
        $data = CreateEntryData::fromInput($request->all());
        $result = $create->execute($data, AccessNode::tenant($context->accountId()), $side, $request->all());
        ApiPage::toast($side->label().' '.$result['number'].($data->settlement === null ? ' cadastrada.'
            : ($side === EntryDirection::Receivable ? ' cadastrada e recebimento registrado.' : ' cadastrada e pagamento registrado.')));

        return response()->json($result);
    }

    public function update(Request $request, OrganizationContext $context, UpdateEntryAction $update, int $id, string $direction): JsonResponse
    {
        $update->execute(
            UpdateEntryData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
        );
        ApiPage::toast('Alterações salvas.');

        return response()->json([]);
    }

    public function cancel(Request $request, OrganizationContext $context, CancelEntryAction $cancel, int $id, string $direction): JsonResponse
    {
        $cancel->execute(
            CancelEntryData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
        );
        ApiPage::toast('Lançamento cancelado.');

        return response()->json([]);
    }

    public function settle(Request $request, OrganizationContext $context, CreateSettlementAction $settle, int $id, string $direction): JsonResponse
    {
        $side = EntryDirection::from($direction);
        $result = $settle->execute(
            CreateSettlementData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $side,
            $id,
            $request->all(),
        );
        ApiPage::toast($side === EntryDirection::Receivable ? 'Recebimento registrado.' : 'Pagamento registrado.');

        return response()->json($result);
    }

    public function reverse(
        Request $request,
        OrganizationContext $context,
        ReverseSettlementAction $reverse,
        int $id,
        int $operation,
        string $direction,
    ): JsonResponse {
        $side = EntryDirection::from($direction);
        $result = $reverse->execute(
            ReverseSettlementData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $side,
            $id,
            $operation,
        );
        ApiPage::toast($side === EntryDirection::Receivable ? 'Recebimento estornado.' : 'Pagamento estornado.');

        return response()->json($result);
    }

    public function refund(Request $request, OrganizationContext $context, CreateRefundAction $refund, int $id, string $direction): JsonResponse
    {
        $result = $refund->execute(
            CreateRefundData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
            $request->all(),
        );
        ApiPage::toast('Devolução registrada.');

        return response()->json($result);
    }

    public function reverseRefund(
        Request $request,
        OrganizationContext $context,
        ReverseRefundAction $reverse,
        int $id,
        int $operation,
        string $direction,
    ): JsonResponse {
        $result = $reverse->execute(
            ReverseSettlementData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
            $operation,
        );
        ApiPage::toast('Devolução estornada.');

        return response()->json($result);
    }

    public function reschedule(
        Request $request,
        OrganizationContext $context,
        RescheduleInstallmentAction $reschedule,
        int $id,
        int $installment,
        string $direction,
    ): JsonResponse {
        $data = RescheduleInstallmentData::fromInput($request->all());
        $reschedule->execute(
            $data,
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
            $installment,
        );
        ApiPage::toast($data->correction ? 'Vencimento corrigido.' : 'Vencimento alterado.');

        return response()->json([]);
    }

    public function undoReschedule(
        Request $request,
        OrganizationContext $context,
        UndoRescheduleAction $undo,
        int $id,
        int $installment,
        string $direction,
    ): JsonResponse {
        $undo->execute(
            UndoRescheduleData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
            $installment,
        );
        ApiPage::toast('Vencimento anterior restaurado.');

        return response()->json([]);
    }

    /** As buscas da ficha servem ao cadastro e à edição. */
    private function authorizeEditing(EntryDirection $side, AccessNode $node): void
    {
        if (! $this->authorize->abilities($side, $node)['update']) {
            $this->authorize->execute($side, 'create', $node);
        }
    }
}
