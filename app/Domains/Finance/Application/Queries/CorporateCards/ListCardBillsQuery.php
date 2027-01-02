<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Application\Data\CorporateCards\ListCardBillsData;
use App\Domains\Finance\Domain\Enums\CardBillStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Faturas e ciclos ainda sem fatura, na mesma lista. O ciclo é só um agrupamento das parcelas a faturar. */
final readonly class ListCardBillsQuery
{
    /** @return LengthAwarePaginator<array-key,array<string,mixed>> */
    public function execute(FinanceContext $context, ListCardBillsData $filters): LengthAwarePaginator
    {
        $today = $context->today->toDateString();
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = self::source($context->companyId)
            ->when($filters->cardId !== null, fn (Builder $query) => $query->where('card_id', $filters->cardId))
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('card_name', $needle)->orWhereLike('description', $needle)))
            ->when($filters->from !== null, fn (Builder $query) => $query->where('due_on', '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn (Builder $query) => $query->where('due_on', '<=', $filters->to?->toDateString()))
            ->when($filters->status === 'pending', fn (Builder $query) => $query->whereNull('reopened_at')
                ->where(fn (Builder $pending) => $pending->whereNull('bill_id')->orWhereColumn('paid', '<', 'total')))
            ->when($filters->status === 'cycle', fn (Builder $query) => $query->whereNull('bill_id'))
            ->when($filters->status === 'reopened', fn (Builder $query) => $query->whereNotNull('reopened_at'))
            ->when(in_array($filters->status, ['closed', 'partial', 'paid'], true), fn (Builder $query) => $query
                ->whereNotNull('bill_id')->whereNull('reopened_at'))
            ->when($filters->status === 'closed', fn (Builder $query) => $query->where('paid', 0)->where('total', '>', 0))
            ->when($filters->status === 'partial', fn (Builder $query) => $query->where('paid', '>', 0)->whereColumn('paid', '<', 'total'))
            ->when($filters->due !== '', fn (Builder $query) => $query->whereNull('reopened_at')->whereColumn('paid', '<', 'total')
                ->where('due_on', $filters->due === 'overdue' ? '<' : '>=', $today))
            ->when($filters->status === 'paid', fn (Builder $query) => $query->whereColumn('paid', '>=', 'total'))
            ->orderBy('due_on')->orderBy('card_name')->orderBy('closed_on')->paginate($filters->perPage)->withQueryString()
            ->through(static fn (\stdClass $row): array => self::present($row, $today));

        return $rows;
    }

    public static function source(int $companyId): Builder
    {
        $cycles = CorporateChargeQuery::open()->join('corporate_cards as card', 'card.id', '=', 'charge.card_id')
            ->where('charge.company_id', $companyId)->groupBy('charge.card_id', 'charge.closing_on', 'card.name', 'card.last_digits')
            ->selectRaw("NULL as bill_id, charge.card_id, card.name || ' final ' || card.last_digits as card_name, charge.closing_on as closed_on,
                MIN(charge.due_on) as due_on, NULL as reference_month, NULL as description, NULL as printed_total,
                NULL as reopened_at, COUNT(*) as items, MAX(purchase.updated_at) as changed_at, NULL as paid_at")
            ->selectRaw('SUM('.CorporateChargeQuery::NET.') as total, 0 as paid');
        $bills = DB::table('corporate_card_bills as bill')->where('bill.company_id', $companyId)
            ->selectRaw('bill.id as bill_id, bill.card_id, bill.card_name, bill.closed_on, bill.due_on, bill.reference_month,
                bill.description, bill.printed_total, bill.reopened_at,
                (SELECT COUNT(*) FROM corporate_card_bill_charges part WHERE part.bill_id = bill.id) as items, bill.updated_at as changed_at,
                (SELECT MAX(operation.created_at) FROM corporate_card_bill_payments payment JOIN financial_operations operation
                    ON operation.id = payment.operation_id OR operation.reversal_of_id = payment.operation_id
                    WHERE payment.bill_id = bill.id) as paid_at')
            ->selectRaw('bill.total, '.CorporateChargeQuery::PAID.' as paid');

        return DB::query()->fromSub($bills->unionAll($cycles), 'bills');
    }

    /** @return array<string,mixed> */
    public static function present(\stdClass $row, string $today): array
    {
        $total = Money::of($row->total);
        $paid = Money::of($row->paid);
        $closed = substr((string) $row->closed_on, 0, 10);
        $due = substr((string) $row->due_on, 0, 10);
        $status = $row->bill_id === null ? ($closed > $today ? 'cycle' : 'to-close')
            : CardBillStatus::of($total, $paid, $row->reopened_at !== null)->value;
        $open = in_array($status, ['closed', 'partial'], true) ? $total->minus($paid) : Money::zero();

        return [
            'key' => $row->bill_id === null ? 'cycle-'.$row->card_id.'-'.$closed : 'bill-'.$row->bill_id, 'id' => $row->bill_id,
            'card_id' => (string) $row->card_id, 'card' => $row->card_name,
            'reference' => $row->reference_month === null ? null : CorporateChargeQuery::month($row->reference_month),
            'description' => $row->description, 'closed_on' => $closed, 'due_on' => $due, 'items' => (int) $row->items,
            'total' => $total->decimal(), 'paid' => $paid->decimal(), 'open' => $open->decimal(), 'status' => $status,
            'changed_at' => substr(max((string) $row->changed_at, (string) $row->paid_at), 0, 19),
            'overdue' => $open->isPositive() && $due < $today,
        ];
    }
}
