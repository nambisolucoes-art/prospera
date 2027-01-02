<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Application\Data\Cards\ListCardReceivablesData;
use App\Domains\Finance\Domain\Enums\CardPendingNature;
use App\Domains\Finance\Domain\Enums\CardReceivableStatus;
use App\Domains\Finance\Domain\ValueObjects\CardReceivableBalance;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Repasses das operadoras, com a última compensação e a pendência que ela deixou. */
final readonly class ListCardReceivablesQuery
{
    private const OPEN = 'receivable.gross - receivable.cleared_amount';

    public function __construct(private CardReceivableSourceQuery $source) {}

    /** @return array{rows:LengthAwarePaginator<array-key,array<string,mixed>>,totals:array<string,string|int>} */
    public function execute(FinanceContext $context, ListCardReceivablesData $filters, bool $balances): array
    {
        $query = $this->filtered($context, $filters);
        $totals = (clone $query)->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN sale.reversal_operation_id IS NULL AND '.self::OPEN.' > 0 THEN 1 ELSE 0 END) as open_count')
            ->selectRaw('SUM(CASE WHEN sale.reversal_operation_id IS NULL THEN '.self::OPEN.' ELSE 0 END) as open')
            ->selectRaw(
                'SUM(CASE WHEN sale.reversal_operation_id IS NULL AND receivable.due_on <= ? THEN '.self::OPEN.' ELSE 0 END) as expected',
                [$context->today->toDateString()],
            )
            ->selectRaw('SUM(receivable.cleared_amount) as cleared')->first();

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $query
            // Nunca pela situação: compensar, corrigir ou desfazer deixa o recebível onde estava, junto dos da mesma venda.
            ->when($filters->order === 'due', fn (Builder $query) => $query->orderBy('receivable.due_on'))
            ->orderByDesc('sale.sold_on')->orderByDesc('sale.id')->orderBy('receivable.sequence')
            ->paginate($filters->perPage, [...CardReceivableSourceQuery::columns(), DB::raw('(SELECT MIN(installment.id)
                FROM financial_installments installment WHERE installment.entry_id = entry.id) as installment_id'), 'last.nature', 'last.cleared_on', 'last.account_name', 'last.operation_id as deposit_id'])
            ->withQueryString()->through(fn (\stdClass $row): array => self::present($row, $context->today->toDateString()));

        return ['rows' => $rows, 'totals' => [
            'open_count' => (int) $totals?->open_count,
            ...($balances ? [
                'open' => Money::of($totals?->open)->decimal(), 'expected' => Money::of($totals?->expected)->decimal(),
                'cleared' => Money::of($totals?->cleared)->decimal(),
            ] : []),
        ]];
    }

    /** @return list<int> Repasses em aberto do filtro inteiro, até o limite mais um */
    public function openIds(FinanceContext $context, ListCardReceivablesData $filters, int $limit): array
    {
        return array_values($this->filtered($context, $filters)->whereNull('sale.reversal_operation_id')
            ->whereRaw(self::OPEN.' > 0')->orderBy('receivable.due_on')->orderBy('receivable.id')->limit($limit + 1)
            ->pluck('receivable.id')->map(intval(...))->all());
    }

    /** @return array<string,mixed> */
    public static function present(\stdClass $row, string $today): array
    {
        $balance = CardReceivableBalance::of($row);
        $gross = Money::of($row->gross);
        $status = CardReceivableStatus::of(
            $gross,
            Money::of($row->cleared_amount),
            $row->reversal_operation_id !== null,
        );
        $open = $row->reversal_operation_id === null && $balance->open->isPositive();
        $due = substr((string) $row->due_on, 0, 10);
        $fee = Money::of($row->fee);
        $adjustment = CardReceivableBalance::adjustment($row);

        return [
            'id' => $row->id, 'installment_id' => $row->installment_id ?? null, 'sale_id' => $row->transaction_id, 'due_on' => $due, 'counterparty' => $row->counterparty,
            'terminal' => $row->terminal_name, 'receipt' => $row->receipt, 'sequence' => $row->sequence,
            'installments' => $row->installments, 'sold_on' => substr((string) $row->sold_on, 0, 10),
            'gross' => $gross->decimal(), 'fee' => $fee->decimal(),
            'net' => $gross->minus($fee)->decimal(),
            'adjustment' => $adjustment->decimal(), 'expected' => $open ? $balance->net()->decimal() : '0.00',
            'charged' => $row->cleared_fee, 'open' => $open ? $balance->open->decimal() : '0.00',
            'status' => $status->value, 'overdue' => $open && $due < $today,
            'nature' => $open && ($row->nature ?? null) !== null ? CardPendingNature::from($row->nature)->label() : null,
            'cleared_on' => ($row->cleared_on ?? null) === null ? null : substr((string) $row->cleared_on, 0, 10),
            'account' => $row->account_name ?? $row->settlement_account,
            // Último depósito que vale, para corrigir ou desfazer a partir da listagem.
            'deposit_id' => $row->deposit_id ?? null,
        ];
    }

    private function filtered(FinanceContext $context, ListCardReceivablesData $filters): Builder
    {
        $latest = self::standing()->groupBy('item.receivable_id')->select('item.receivable_id')->selectRaw('MAX(item.id) as item_id');
        $last = DB::table('card_clearing_items as item')->joinSub($latest, 'latest', 'latest.item_id', '=', 'item.id')
            ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->select(['item.receivable_id', 'item.nature', 'clearing.effective_on as cleared_on', 'clearing.account_name', 'clearing.operation_id']);
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $date = ['due' => 'receivable.due_on', 'cleared' => 'last.cleared_on', 'sold' => 'sale.sold_on'][$filters->dateType];
        $open = self::OPEN.' > 0';

        return $this->source->execute($context->companyId)
            ->leftJoinSub($last, 'last', 'last.receivable_id', '=', 'receivable.id')
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike(DB::raw(CardReceivableSourceQuery::COUNTERPARTY), $needle)->orWhereLike('sale.receipt', $needle)
                ->orWhereLike('entry.document_number', $needle)
                ->when(ctype_digit($filters->search), fn (Builder $number) => $number
                    ->orWhere('entry.number', (int) $filters->search))
                // Também pelo depósito: referência ou número da operação.
                ->orWhereExists(fn (Builder $deposit) => $deposit->from('card_clearing_items as part')
                    ->join('card_clearings as found', 'found.id', '=', 'part.clearing_id')
                    ->join('financial_operations as operation', 'operation.id', '=', 'found.operation_id')
                    ->whereColumn('part.receivable_id', 'receivable.id')
                    ->where(fn (Builder $either) => $either->whereLike('found.reference', $needle)
                        ->when(ctype_digit($filters->search), fn (Builder $number) => $number
                            ->orWhere('operation.number', (int) $filters->search))))))
            ->when($filters->saleId !== null, fn (Builder $query) => $query->where('sale.id', $filters->saleId))
            ->when($filters->terminalId !== null, fn (Builder $query) => $query->where('sale.terminal_id', $filters->terminalId))
            ->when($filters->accountId !== null, fn (Builder $query) => $query
                ->where('terminal.settlement_account_id', $filters->accountId))
            ->when($filters->from !== null, fn (Builder $query) => $query->where($date, '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn (Builder $query) => $query->where($date, '<=', $filters->to?->toDateString()))
            ->when($filters->status === 'reversed', fn (Builder $query) => $query->whereNotNull('sale.reversal_operation_id'))
            ->when(! in_array($filters->status, ['reversed', 'adjustment', ''], true), fn (Builder $query) => $query
                ->whereNull('sale.reversal_operation_id'))
            ->when(in_array($filters->status, ['open', 'pending'], true), fn (Builder $query) => $query->whereRaw($open))
            ->when($filters->due !== '', fn (Builder $query) => $query->whereNull('sale.reversal_operation_id')->whereRaw($open)
                ->where('receivable.due_on', $filters->due === 'overdue' ? '<' : '>=', $context->today->toDateString()))
            ->when($filters->status === 'pending', fn (Builder $query) => $query->whereNotNull('last.nature'))
            ->when($filters->status === 'cleared', fn (Builder $query) => $query->where('receivable.cleared_amount', '>', 0))
            ->when($filters->status === 'adjustment', fn (Builder $query) => $query->whereNotNull('sale.reversal_operation_id')
                ->whereColumn('receivable.adjusted_amount', '<', 'receivable.cleared_amount'));
    }

    /**
     * Itens, ou estornos descontados, de depósitos que ainda valem.
     *
     * @param  'card_clearing_items'|'card_clearing_adjustments'  $table
     */
    public static function standing(string $table = 'card_clearing_items'): Builder
    {
        return DB::table($table.' as item')->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->whereNotExists(fn (Builder $query) => $query->from('financial_operations as reversal')
                ->whereColumn('reversal.reversal_of_id', 'clearing.operation_id'));
    }
}
