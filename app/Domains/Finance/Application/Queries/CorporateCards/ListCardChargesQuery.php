<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Domain\Enums\CorporateChargeStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Parcelas e créditos dos cartões da empresa, uma linha cada, com a despesa de origem e a fatura. */
final readonly class ListCardChargesQuery
{
    /** @return LengthAwarePaginator<array-key,array<string,mixed>> */
    public function execute(FinanceContext $context, ListCardChargesData $filters): LengthAwarePaginator
    {
        $today = $context->today->toDateString();
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $date = ['due' => 'COALESCE(bill.due_on, charge.due_on)', 'closing' => 'COALESCE(bill.closed_on, charge.closing_on)',
            'purchase' => 'purchase.purchased_on'][$filters->dateType];
        $paid = CorporateChargeQuery::PAID.' >= bill.total';
        $open = "bill.id IS NULL AND purchase.reversal_operation_id IS NULL AND charge.reversal_operation_id IS NULL
            AND (charge.direction = 'credit' OR charge.amount > charge.cancelled_amount) AND NOT ".CorporateChargeQuery::REFUNDED;
        $query = self::withOrigin(CorporateChargeQuery::base())->where('charge.company_id', $context->companyId)
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('people.name', $needle)->orWhereLike('purchase.receipt', $needle)
                ->orWhereLike('purchase.description', $needle)->orWhereLike('entry.document_number', $needle)
                ->when(ctype_digit($filters->search), fn (Builder $number) => $number->orWhere('entry.number', (int) $filters->search))))
            ->when($filters->cardId !== null, fn (Builder $query) => $query->where('charge.card_id', $filters->cardId))
            ->when($filters->billId !== null, fn (Builder $query) => $query->where('bill.id', $filters->billId))
            ->when($filters->reference !== null, fn (Builder $query) => $query->where('bill.reference_month', $filters->reference))
            ->when($filters->from !== null, fn (Builder $query) => $query->whereRaw($date.' >= ?', [$filters->from?->toDateString()]))
            ->when($filters->to !== null, fn (Builder $query) => $query->whereRaw($date.' <= ?', [$filters->to?->toDateString()]))
            ->when($filters->status === '', fn (Builder $query) => $query
                ->whereRaw("(({$open}) OR (bill.id IS NOT NULL AND NOT {$paid}))"))
            ->when($filters->status === 'planned', fn (Builder $query) => $query->whereRaw($open)->where('charge.closing_on', '>', $today))
            ->when($filters->status === 'unbilled', fn (Builder $query) => $query->whereRaw($open)->where('charge.closing_on', '<=', $today))
            ->when($filters->status === 'billed', fn (Builder $query) => $query->whereNotNull('bill.id')->whereRaw("NOT {$paid}"))
            ->when($filters->status === 'paid', fn (Builder $query) => $query->whereNotNull('bill.id')->whereRaw($paid))
            ->when($filters->status === 'credit', fn (Builder $query) => $query->where('charge.direction', 'credit'))
            ->when($filters->status === 'cancelled', fn (Builder $query) => $query->where(fn (Builder $gone) => $gone
                ->whereNotNull('purchase.reversal_operation_id')->orWhereNotNull('charge.reversal_operation_id')
                ->orWhere('charge.cancelled_amount', '>', 0)));

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = CorporateChargeQuery::withStatus($query->select(self::columns()))
            ->orderByRaw('COALESCE(bill.due_on, charge.due_on)')->orderBy('charge.id')->paginate($filters->perPage)->withQueryString()
            ->through(static fn (\stdClass $row): array => self::present($row, $today));

        return $rows;
    }

    public static function withOrigin(Builder $query): Builder
    {
        return $query->leftJoin('financial_settlement_payments as paid_by', 'paid_by.id', '=', 'purchase.payment_id')
            ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', 'paid_by.settlement_id')
            ->leftJoin('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->leftJoin('people', 'people.id', '=', 'suppliers.person_id');
    }

    /** @return list<string|Expression> */
    public static function columns(): array
    {
        return [
            'charge.*', 'purchase.card_name', 'purchase.receipt', 'purchase.description', 'purchase.installments', 'purchase.purchased_on',
            'purchase.operation_id as opening_operation_id', 'entry.id as entry_id', 'entry.number as entry_number',
            'people.name as supplier', 'bill.due_on as bill_due_on',
            DB::raw('(SELECT MIN(part.id) FROM financial_installments part WHERE part.entry_id = entry.id) as installment_id'),
            DB::raw('(SELECT refund.operation_id FROM corporate_card_credit_refunds refund WHERE refund.charge_id = charge.id
                AND NOT EXISTS (SELECT 1 FROM financial_operations reversal
                    WHERE reversal.reversal_of_id = refund.operation_id)) as refund_operation_id'),
        ];
    }

    /** @return array<string,mixed> */
    public static function present(\stdClass $row, string $today): array
    {
        $status = CorporateChargeQuery::status($row, $today);
        $credit = $row->direction === 'credit';
        $open = in_array($status, [CorporateChargeStatus::Planned, CorporateChargeStatus::Unbilled], true);
        $net = Money::of($row->amount)->minus(Money::of($row->cancelled_amount));

        return [
            'id' => $row->id, 'purchase_id' => $row->purchase_id, 'card_id' => (string) $row->card_id, 'card' => $row->card_name,
            'supplier' => $row->supplier ?? $row->description, 'receipt' => $row->receipt, 'credit' => $credit,
            'purchased_on' => substr((string) ($credit ? $row->posted_on : $row->purchased_on), 0, 10), 'sequence' => $row->sequence,
            'installments' => $row->installments, 'closing_on' => substr((string) $row->closing_on, 0, 10),
            'due_on' => substr((string) ($row->bill_due_on ?? $row->due_on), 0, 10),
            'closed_on' => $row->bill_closed_on === null ? null : substr((string) $row->bill_closed_on, 0, 10),
            'amount' => ($credit ? $net->negated() : $net)->decimal(), 'original' => $row->amount, 'cancelled' => $row->cancelled_amount,
            'status' => $status->value, 'open' => $open, 'bill_id' => $row->bill_id,
            'bill' => $row->bill_reference === null ? null : CorporateChargeQuery::month($row->bill_reference),
            'entry_id' => $row->entry_id, 'installment_id' => $row->installment_id, 'refund_operation_id' => $row->refund_operation_id,
            'entry_number' => $row->entry_number, 'opening_operation_id' => $row->opening_operation_id,
        ];
    }
}
