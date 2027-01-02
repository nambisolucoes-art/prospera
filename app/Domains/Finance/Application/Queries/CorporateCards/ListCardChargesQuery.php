<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Domain\Enums\CorporateChargeStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Parcelas e créditos dos cartões de crédito, uma linha cada, com a despesa de origem e a fatura. */
final readonly class ListCardChargesQuery
{
    /** Mês da fatura: o da fatura vigente ou, em aberto, o do vencimento previsto. */
    public const REFERENCE = 'COALESCE(bill.reference_month, SUBSTR(CAST(charge.due_on AS TEXT), 1, 7))';

    private const OPEN = 'bill.id IS NULL AND charge.reversal_operation_id IS NULL AND NOT '.CorporateChargeQuery::REFUNDED;

    /** @return LengthAwarePaginator<array-key,array<string,mixed>> */
    public function execute(FinanceContext $context, ListCardChargesData $filters): LengthAwarePaginator
    {
        $today = $context->today->toDateString();

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $this->ordered($context, $filters)->paginate($filters->perPage)->withQueryString()
            ->through(static fn (\stdClass $row): array => self::present($row, $context));

        return $rows;
    }

    public function ordered(FinanceContext $context, ListCardChargesData $filters): Builder
    {
        return CorporateChargeQuery::withStatus($this->filtered($context, $filters)->select(self::columns()))
            ->orderByRaw('COALESCE(bill.due_on, charge.due_on)')->orderBy('purchase.purchased_on')->orderBy('charge.id');
    }

    /** Quantas parcelas do filtro ainda podem ser faturadas. */
    public function openCount(FinanceContext $context, ListCardChargesData $filters): int
    {
        return $this->filtered($context, $filters)->whereRaw(self::OPEN)->count();
    }

    /** @return list<int> Parcelas do filtro que ainda podem ser faturadas */
    public function openIds(FinanceContext $context, ListCardChargesData $filters, int $limit): array
    {
        return array_values($this->filtered($context, $filters)->whereRaw(self::OPEN)->orderBy('charge.id')->limit($limit)
            ->pluck('charge.id')->map(intval(...))->all());
    }

    /** Sem cartão escolhido, a lista fica vazia, como o Extrato sem conta. */
    public function filtered(FinanceContext $context, ListCardChargesData $filters): Builder
    {
        $today = $context->today->toDateString();
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $date = ['due' => 'COALESCE(bill.due_on, charge.due_on)', 'closing' => 'COALESCE(bill.closed_on, charge.closing_on)',
            'purchase' => 'purchase.purchased_on'][$filters->dateType];
        $open = self::OPEN;

        return self::withOrigin(CorporateChargeQuery::base())->where('charge.company_id', $context->companyId)
            ->where('charge.card_id', $filters->cardId ?? 0)
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('people.name', $needle)->orWhereLike('purchase.receipt', $needle)
                ->orWhereLike('purchase.description', $needle)->orWhereLike('entry.document_number', $needle)
                ->orWhereLike('bill.description', $needle)
                ->when(ctype_digit($filters->search), fn (Builder $number) => $number->orWhere('entry.number', (int) $filters->search))))
            ->when($filters->reference !== null, fn (Builder $query) => $query->whereRaw(self::REFERENCE.' = ?', [$filters->reference]))
            ->when($filters->from !== null, fn (Builder $query) => $query->whereRaw($date.' >= ?', [$filters->from?->toDateString()]))
            ->when($filters->to !== null, fn (Builder $query) => $query->whereRaw($date.' <= ?', [$filters->to?->toDateString()]))
            ->when($filters->due !== '', fn (Builder $query) => $query->where('charge.direction', 'charge')->whereRaw($open)
                ->whereRaw('COALESCE(bill.due_on, charge.due_on) '.($filters->due === 'overdue' ? '<' : '>=').' ?', [$today]))
            ->when($filters->status === 'open', fn (Builder $query) => $query->whereRaw($open))
            ->when($filters->status === 'billed', fn (Builder $query) => $query->whereNotNull('bill.id'))
            ->when($filters->status === 'credit', fn (Builder $query) => $query->where('charge.direction', 'credit'))
            ->when($filters->status === 'cancelled', fn (Builder $query) => $query->whereNotNull('charge.reversal_operation_id'));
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
            'bill.description as bill_description', 'bill.created_at as billed_at',
            DB::raw('(SELECT MIN(part.id) FROM financial_installments part WHERE part.entry_id = entry.id) as installment_id'),
        ];
    }

    /** @return array<string,mixed> */
    public static function present(\stdClass $row, FinanceContext $context): array
    {
        $today = $context->today->toDateString();
        $status = CorporateChargeQuery::status($row, $today);
        $credit = $row->direction === 'credit';
        $open = in_array($status, [CorporateChargeStatus::Planned, CorporateChargeStatus::Unbilled], true);
        $amount = Money::of($row->amount);
        $due = substr((string) ($row->bill_due_on ?? $row->due_on), 0, 10);

        return [
            'id' => $row->id, 'purchase_id' => $row->purchase_id, 'card_id' => (string) $row->card_id, 'card' => $row->card_name,
            'supplier' => $row->supplier ?? $row->description, 'receipt' => $row->receipt, 'credit' => $credit,
            'purchased_on' => substr((string) ($credit ? $row->posted_on : $row->purchased_on), 0, 10), 'sequence' => $row->sequence,
            'installments' => $row->installments, 'closing_on' => substr((string) $row->closing_on, 0, 10),
            'due_on' => $due, 'overdue' => $open && ! $credit && $due < $today,
            'closed_on' => $row->bill_closed_on === null ? null : substr((string) $row->bill_closed_on, 0, 10),
            'amount' => ($credit ? $amount->negated() : $amount)->decimal(),
            'status' => $status->value, 'open' => $open, 'bill_id' => $row->bill_id,
            'bill' => $row->bill_reference === null ? null : CorporateChargeQuery::month($row->bill_reference),
            'bill_title' => $row->bill_id === null ? null : ($row->bill_description ?? 'Fatura '.CorporateChargeQuery::month($row->bill_reference)),
            'billed_on' => $row->billed_at === null ? null
                : CarbonImmutable::parse($row->billed_at, 'UTC')->setTimezone($context->timezone)->toDateString(),
            'entry_id' => $row->entry_id, 'installment_id' => $row->installment_id, 'remainder' => false,
            'entry_number' => $row->entry_number, 'opening_operation_id' => $row->opening_operation_id,
        ];
    }
}
