<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Domain\Enums\CardPendingNature;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Repasse com a venda e os depósitos que o compensaram, e a composição de um depósito. */
final readonly class CardClearingDetailsQuery
{
    public function __construct(
        private CardReceivableSourceQuery $source,
        private CardSaleDetailsQuery $sales,
        private PrepareCardClearingQuery $prepare,
    ) {}

    /** @return array<string,mixed> */
    public function receivable(FinanceContext $context, int $id): array
    {
        $row = $this->source->execute($context->companyId)->where('receivable.id', $id)
            ->first(CardReceivableSourceQuery::columns());
        abort_if($row === null, 404);

        return [
            ...ListCardReceivablesQuery::present($row, $context->today->toDateString()),
            'settlement_account' => $row->settlement_account, 'operator' => $row->operator,
            'entry' => $row->entry_id === null ? null : [
                'number' => $row->entry_number, 'installment_id' => DB::table('financial_installments')
                    ->where('entry_id', $row->entry_id)->min('id'),
            ],
            'sale' => $this->sales->bySale(collect([$row->transaction_id]))[$row->transaction_id],
            'clearings' => $this->clearings(DB::table('card_clearing_items as item')
                ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')->where('item.receivable_id', $id))
                ->get(['clearing.operation_id', 'operation.number', 'clearing.effective_on', 'clearing.account_name', 'clearing.reference',
                    'item.gross', 'item.fee', 'item.net', 'item.pending', 'item.nature', 'item.note',
                    'reversal.number as reversed_by'])
                ->map(static fn (\stdClass $item): array => self::item($item) + [
                    'operation_id' => $item->operation_id, 'number' => $item->number, 'account' => $item->account_name,
                    'date' => substr((string) $item->effective_on, 0, 10), 'reference' => $item->reference,
                    'reversed_by' => $item->reversed_by,
                ])->all(),
            // Estorno já descontado pela operadora, e em qual depósito.
            'discounts' => $this->clearings(DB::table('card_clearing_adjustments as item')
                ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')->where('item.receivable_id', $id))
                ->whereNull('reversal.id')->get(['operation.number', 'clearing.effective_on', 'item.amount'])
                ->map(static fn (\stdClass $item): array => [
                    'number' => $item->number, 'date' => substr((string) $item->effective_on, 0, 10), 'amount' => $item->amount,
                ])->all(),
        ];
    }

    /** @return array<string,mixed> */
    public function deposit(FinanceContext $context, int $operationId): array
    {
        $row = $this->clearings(DB::table('card_clearings as clearing'))->join('users', 'users.id', '=', 'operation.user_id')
            ->leftJoin('users as undoer', 'undoer.id', '=', 'reversal.user_id')
            ->leftJoin('financial_operations as replaced', 'replaced.id', '=', 'operation.replaces_operation_id')
            ->leftJoin('financial_operations as replacement', 'replacement.replaces_operation_id', '=', 'operation.id')
            ->leftJoin('financial_entries as fee', 'fee.id', '=', 'clearing.fee_entry_id')
            ->where('clearing.company_id', $context->companyId)->where('clearing.operation_id', $operationId)
            ->first(['clearing.*', 'operation.number', 'operation.created_at as registered_at', 'users.name as user',
                'reversal.number as reversed_by', 'reversal.reason as reversal_reason', 'reversal.created_at as reversed_at',
                'undoer.name as reversed_user', 'replaced.number as replaces', 'replacement.number as replaced_by',
                'fee.number as fee_number']);
        abort_if($row === null, 404);
        $items = DB::table('card_clearing_items as item')
            ->join('card_receivables as receivable', 'receivable.id', '=', 'item.receivable_id')
            ->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->leftJoin('financial_settlement_payments as payment', 'payment.id', '=', 'sale.payment_id')
            ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->leftJoin('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('people as person', 'person.id', '=', 'customers.person_id')
            ->where('item.clearing_id', $row->id)->orderBy('receivable.due_on')->orderBy('receivable.id')
            ->get(['item.*', 'receivable.sequence', 'receivable.due_on', 'sale.installments', 'sale.receipt', 'sale.terminal_name',
                'sale.sold_on', 'entry.number as entry_number', 'entry.document_number',
                DB::raw(CardReceivableSourceQuery::COUNTERPARTY.' as counterparty'),
                DB::raw('CASE WHEN EXISTS (SELECT 1 FROM financial_settlements as undone WHERE undone.reverses_settlement_id = settlement.id) THEN 1 ELSE 0 END as sale_reversed')]);

        return [
            'operation_id' => $row->operation_id, 'number' => $row->number, 'date' => substr((string) $row->effective_on, 0, 10),
            'operator' => $row->operator_name, 'financial_account_id' => (string) $row->financial_account_id,
            'account' => $row->account_name, 'reference' => $row->reference, 'gross' => $row->gross, 'fee' => $row->fee,
            'adjustments_total' => $row->adjustments, 'deposited' => $row->deposited, 'expected_fee' => $row->expected_fee,
            'fee_reason' => $row->fee_reason, 'user' => $row->user, 'registered_at' => $row->registered_at,
            'replaces' => $row->replaces, 'replaced_by' => $row->replaced_by,
            'reversal' => $row->reversed_by === null ? null : [
                'number' => $row->reversed_by, 'reason' => $row->reversal_reason, 'at' => $row->reversed_at, 'by' => $row->reversed_user,
            ],
            'fee_entry' => $row->fee_entry_id === null ? null : [
                'number' => $row->fee_number, 'installment_id' => DB::table('financial_installments')
                    ->where('entry_id', $row->fee_entry_id)->value('id'),
            ],
            'adjustments' => DB::table('card_clearing_adjustments as item')
                ->join('card_receivables as receivable', 'receivable.id', '=', 'item.receivable_id')
                ->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
                ->leftJoin('financial_settlement_payments as payment', 'payment.id', '=', 'sale.payment_id')
                ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
                ->leftJoin('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
                ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
                ->leftJoin('people as person', 'person.id', '=', 'customers.person_id')
                ->where('item.clearing_id', $row->id)->orderBy('item.id')
                ->get(['item.receivable_id', 'item.amount', 'receivable.sequence', 'sale.installments', 'sale.receipt',
                    DB::raw(CardReceivableSourceQuery::COUNTERPARTY.' as counterparty')])->all(),
            'items' => $items->map(static fn (\stdClass $item): array => self::item($item) + [
                'receivable_id' => $item->receivable_id, 'due_on' => substr((string) $item->due_on, 0, 10),
                'counterparty' => $item->counterparty, 'terminal' => $item->terminal_name, 'receipt' => $item->receipt,
                'sold_on' => substr((string) $item->sold_on, 0, 10), 'entry_number' => $item->entry_number,
                'document_number' => $item->document_number,
                'sequence' => $item->sequence, 'installments' => $item->installments, 'nature_key' => $item->nature,
                'sale_reversed' => (bool) $item->sale_reversed,
            ])->all(),
        ];
    }

    /** @return array<string,mixed> Prévia para corrigir: saldos como ficam depois de desfazer este depósito */
    public function correction(FinanceContext $context, int $operationId): array
    {
        $deposit = $this->deposit($context, $operationId);
        abort_if($deposit['reversal'] !== null, 404);
        $restoring = [];
        foreach ($deposit['items'] as $item) {
            $restoring[(int) $item['receivable_id']] = ['gross' => Money::of($item['gross']), 'fee' => Money::of($item['fee'])];
        }

        return ['deposit' => $deposit, ...$this->prepare->execute($context, array_keys($restoring), $restoring, $operationId)];
    }

    /** @return array<string,mixed> */
    private static function item(\stdClass $item): array
    {
        return [
            'gross' => $item->gross, 'fee' => $item->fee, 'net' => $item->net, 'pending' => $item->pending,
            'nature' => $item->nature === null ? null : CardPendingNature::from($item->nature)->label(), 'note' => $item->note,
        ];
    }

    private function clearings(Builder $query): Builder
    {
        return $query->join('financial_operations as operation', 'operation.id', '=', 'clearing.operation_id')
            ->leftJoin('financial_operations as reversal', 'reversal.reversal_of_id', '=', 'operation.id')->orderBy('operation.id');
    }
}
