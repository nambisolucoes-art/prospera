<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Actions\Entries\CancelEntryAction;
use App\Domains\Finance\Application\Actions\Entries\CreateCounterpartyAction;
use App\Domains\Finance\Application\Actions\Entries\CreateEntryAction;
use App\Domains\Finance\Application\Actions\Entries\ExportEntriesAction;
use App\Domains\Finance\Application\Actions\Entries\PrintEntryDocumentAction;
use App\Domains\Finance\Application\Actions\Entries\RenegotiateEntryAction;
use App\Domains\Finance\Application\Actions\Entries\UndoRenegotiationAction;
use App\Domains\Finance\Application\Actions\Entries\UpdateEntryAction;
use App\Domains\Finance\Application\Actions\Settlements\CreateRefundAction;
use App\Domains\Finance\Application\Actions\Settlements\CreateSettlementAction;
use App\Domains\Finance\Application\Actions\Settlements\ReverseBatchAction;
use App\Domains\Finance\Application\Actions\Settlements\ReverseRefundAction;
use App\Domains\Finance\Application\Actions\Settlements\ReverseSettlementAction;
use App\Domains\Finance\Application\Actions\Settlements\SettleBatchAction;
use App\Domains\Finance\Application\Data\Entries\CancelEntryData;
use App\Domains\Finance\Application\Data\Entries\CreateEntryData;
use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Application\Data\Entries\RenegotiateEntryData;
use App\Domains\Finance\Application\Data\Entries\UndoRenegotiationData;
use App\Domains\Finance\Application\Data\Entries\UpdateEntryData;
use App\Domains\Finance\Application\Data\Settlements\CreateRefundData;
use App\Domains\Finance\Application\Data\Settlements\CreateSettlementData;
use App\Domains\Finance\Application\Data\Settlements\ReverseBatchData;
use App\Domains\Finance\Application\Data\Settlements\ReverseSettlementData;
use App\Domains\Finance\Application\Data\Settlements\SettleBatchData;
use App\Domains\Finance\Application\Queries\CorporateCards\ListPayableBillsQuery;
use App\Domains\Finance\Application\Queries\Entries\BatchSelectionQuery;
use App\Domains\Finance\Application\Queries\Entries\CarriedBalanceQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryDetailsQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryFilterLabelsQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryFormOptionsQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryLineBalanceQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryRenegotiationQuery;
use App\Domains\Finance\Application\Queries\Entries\ListEntriesQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchCounterpartiesQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchEntryItemsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\EntryReportLayout;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\ApiPage;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Contas a receber e contas a pagar: a mesma tela, com o lado definido pela rota. */
final readonly class EntryController
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
    ) {}

    public function index(Request $request, OrganizationContext $context, ListEntriesQuery $list, EntryFormOptionsQuery $options, ListPayableBillsQuery $bills, EntryFilterLabelsQuery $labels, string $direction): JsonResponse|View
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
            'selected' => $labels->selected($finance, $side, $filters), 'abilities' => $abilities,
            'export_limits' => ['pdf' => EntryReportLayout::Portrait->limit(), 'csv' => EntryReportLayout::Csv->limit()],
            // Nulo para quem não vê Cartões a pagar.
            'card_bills' => ! $billing ? null : ($filters->bills
                ? $bills->execute($finance, $filters, Gate::allows('account.financial-balances.view', $node)) : ['rows' => [], 'count' => 0, 'total' => null]),
            'charge' => $side === EntryDirection::Payable && $abilities['create'] ? $this->cardCharge($finance, $request->integer('encargo')) : null,
            'focus' => DB::table('financial_installments')->where('company_id', $finance->companyId)
                ->where('direction', $side->value)->where('id', $request->integer('parcela'))
                ->first(['entry_id', 'id as installment_id']),
        ]);
    }

    public function export(Request $request, OrganizationContext $context, ExportEntriesAction $export, string $layout, string $direction): Response
    {
        $side = EntryDirection::from($direction);
        $format = EntryReportLayout::from($layout);
        $content = $export->execute(
            AccessNode::tenant($context->accountId()),
            $side,
            $format,
            $request->query(),
            (string) $request->user()?->name,
        );
        $csv = $format === EntryReportLayout::Csv;
        $name = $side === EntryDirection::Receivable ? 'contas-a-receber' : 'contas-a-pagar';
        $headers = [
            'Content-Type' => $csv ? 'text/csv; charset=UTF-8' : 'application/pdf',
            // O PDF abre no leitor do navegador, de onde a pessoa imprime ou baixa.
            'Content-Disposition' => ($csv ? 'attachment' : 'inline').'; filename="'.$name.($csv ? '.csv' : '-'.$format->value.'.pdf').'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ];

        return is_string($content) ? response($content, headers: $headers)
            : response()->stream(static function () use ($content): void {
                fpassthru($content);
            }, headers: $headers);
    }

    /** Recibo, comprovante ou demonstrativo das parcelas marcadas. Abre no leitor do navegador. */
    public function print(Request $request, OrganizationContext $context, PrintEntryDocumentAction $print, string $document, string $direction): Response
    {
        $side = EntryDirection::from($direction);
        $content = $print->execute(
            AccessNode::tenant($context->accountId()),
            $side,
            $document,
            BatchSelectionQuery::ids($request->string('parcelas')->toString()),
        );
        $name = $document === 'recibo' && $side === EntryDirection::Payable ? 'comprovante-de-pagamento' : $document;

        return response($content, headers: [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Buscas dos filtros: para quem lista, e com os cadastros inativos, que continuam nas parcelas antigas. */
    public function filterOptions(Request $request, OrganizationContext $context, SearchCounterpartiesQuery $counterparties, SearchEntryItemsQuery $items, string $kind, string $direction): JsonResponse
    {
        $side = EntryDirection::from($direction);
        $node = AccessNode::tenant($context->accountId());
        $this->authorize->execute($side, 'list', $node);
        $finance = $this->findContext->require($node->accountId);
        $search = mb_substr((string) $request->query('q', ''), 0, 120);
        $page = self::page($request);
        $found = $kind === 'itens' ? $items->execute($node->accountId, $side, $search, $page, withInactive: true)
            : $counterparties->execute($finance, $side, $search, $page, withOverdue: false, withInactive: true);

        return response()->json(['more' => $found['more'], 'options' => array_map(static fn (array $option): array => array_intersect_key(
            $option,
            ['value' => true, 'label' => true, 'document' => true, 'code' => true],
        ), $found['options'])]);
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

        return response()->json($search->execute(
            $finance,
            $side,
            mb_substr((string) $request->query('q', ''), 0, 120),
            self::page($request),
            $this->authorize->abilities($side, $node)['list'],
        ));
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

        return response()->json($search->execute($node->accountId, $side, mb_substr((string) $request->query('q', ''), 0, 120), self::page($request)));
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

    /** Ficha da renegociação: as parcelas escolhidas, com o saldo que passa para o próximo título. */
    public function renegotiation(
        Request $request,
        OrganizationContext $context,
        EntryDetailsQuery $details,
        EntryRenegotiationQuery $renegotiation,
        EntryLineBalanceQuery $balances,
        CarriedBalanceQuery $carried,
        int $id,
        string $direction,
    ): JsonResponse {
        $side = EntryDirection::from($direction);
        $node = AccessNode::tenant($context->accountId());
        $this->authorize->execute($side, 'view', $node);
        $this->authorize->execute($side, 'reschedule', $node);
        $finance = $this->findContext->require($node->accountId);
        $entry = FinancialEntry::query()->where('company_id', $finance->companyId)->where('direction', $side)->findOrFail($id);
        $ids = array_values(array_unique(array_map(intval(...), array_filter(explode(',', $request->string('parcelas')->toString()), ctype_digit(...)))));
        $chosen = $renegotiation->ensureRenegotiable($entry, $ids);
        $shares = $balances->share($entry->id, Money::sum($chosen->pluck('balance')->all()));

        return response()->json([
            'entry' => $details->execute($finance, $side, $id), 'installment_ids' => $ids, 'not_before' => $renegotiation->notBefore($entry, $ids),
            'carried' => array_map(static fn (EntryItem $item): array => [
                'description' => $item->description, 'amount' => $item->gross->decimal(),
                'plan' => $item->plan === null ? null : $item->plan->code.' '.$item->plan->name,
                'centers' => array_map(static fn (EntryLine $line): array => [
                    'name' => $line->center === null ? null : $line->center->code.' '.$line->center->name, 'amount' => $line->net->decimal(),
                ], $item->lines),
            ], $carried->execute($entry, $shares)->items),
        ]);
    }

    public function renegotiate(Request $request, OrganizationContext $context, RenegotiateEntryAction $renegotiate, int $id, string $direction): JsonResponse
    {
        $result = $renegotiate->execute(
            RenegotiateEntryData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
            $request->all(),
        );
        ApiPage::toast('Lançamento '.$result['original_number'].' renegociado no lançamento '.$result['number'].'.');

        return response()->json($result);
    }

    public function undoRenegotiation(
        Request $request,
        OrganizationContext $context,
        UndoRenegotiationAction $undo,
        int $id,
        int $renegotiation,
        string $direction,
    ): JsonResponse {
        $result = $undo->execute(
            UndoRenegotiationData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
            $renegotiation,
        );
        ApiPage::toast('Renegociação estornada. O saldo voltou ao lançamento '.$result['number'].'.');

        return response()->json($result);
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

    /** Parcelas marcadas para a quitação rápida, com o saldo de agora. */
    public function batch(Request $request, OrganizationContext $context, BatchSelectionQuery $selection, string $direction): JsonResponse
    {
        $side = EntryDirection::from($direction);
        $node = AccessNode::tenant($context->accountId());
        $this->authorize->execute($side, 'view', $node);
        $this->authorize->execute($side, 'settle', $node);

        return response()->json(['rows' => $selection->installments(
            $this->findContext->require($node->accountId),
            $side,
            BatchSelectionQuery::ids($request->string('parcelas')->toString()),
        )]);
    }

    public function settleBatch(Request $request, OrganizationContext $context, SettleBatchAction $settle, string $direction): JsonResponse
    {
        $side = EntryDirection::from($direction);
        $result = $settle->execute(SettleBatchData::fromInput($request->all()), AccessNode::tenant($context->accountId()), $side, $request->all());
        ApiPage::toast($result['count'].($side === EntryDirection::Receivable
            ? ($result['count'] === 1 ? ' recebimento registrado' : ' recebimentos registrados')
            : ($result['count'] === 1 ? ' pagamento registrado' : ' pagamentos registrados')).', '.Money::of($result['total'])->formatted().'.');

        return response()->json($result);
    }

    /** Baixas em vigor das parcelas marcadas, para conferir antes de estornar. */
    public function batchSettlements(Request $request, OrganizationContext $context, BatchSelectionQuery $selection, string $direction): JsonResponse
    {
        $side = EntryDirection::from($direction);
        $node = AccessNode::tenant($context->accountId());
        $this->authorize->execute($side, 'view', $node);
        $this->authorize->execute($side, 'reverse', $node);

        return response()->json(['rows' => $selection->settlements(
            $this->findContext->require($node->accountId),
            $side,
            BatchSelectionQuery::ids($request->string('parcelas')->toString()),
        )]);
    }

    public function reverseBatch(Request $request, OrganizationContext $context, ReverseBatchAction $reverse, string $direction): JsonResponse
    {
        $result = $reverse->execute(ReverseBatchData::fromInput($request->all()), AccessNode::tenant($context->accountId()), EntryDirection::from($direction));
        ApiPage::toast($result['count'] === 1 ? '1 baixa estornada.' : $result['count'].' baixas estornadas.');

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

    /** As listas de busca chegam aos poucos, conforme a rolagem. */
    private static function page(Request $request): int
    {
        return min(1000, max(1, $request->integer('page', 1)));
    }

    /** As buscas da ficha servem ao cadastro e à edição. */
    private function authorizeEditing(EntryDirection $side, AccessNode $node): void
    {
        if (! $this->authorize->abilities($side, $node)['update']) {
            $this->authorize->execute($side, 'create', $node);
        }
    }
}
