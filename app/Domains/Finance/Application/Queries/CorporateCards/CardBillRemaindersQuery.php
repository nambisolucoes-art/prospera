<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Domain\Enums\CorporateChargeStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O que falta pagar das faturas anteriores ao título em Contas a pagar. Fica à vista na lista até o faturamento ser
 * desfeito: o de agora só grava quitado.
 */
final readonly class CardBillRemaindersQuery
{
    /** @return list<array<string,mixed>> No mesmo formato das parcelas, com o número da fatura negativo */
    public function rows(FinanceContext $context, ListCardChargesData $filters): array
    {
        $today = $context->today->toDateString();

        return array_values($this->filtered($context, $filters)->map(static function (\stdClass $bill) use ($today): array {
            $due = substr((string) $bill->due_on, 0, 10);
            $closed = substr((string) $bill->closed_on, 0, 10);
            $month = CorporateChargeQuery::month($bill->reference_month);

            return [
                'id' => -$bill->id, 'purchase_id' => null, 'card_id' => (string) $bill->card_id, 'card' => $bill->card_name,
                'supplier' => 'Restante da fatura '.$month, 'receipt' => null, 'credit' => false, 'purchased_on' => $closed,
                'sequence' => 1, 'installments' => 1, 'closing_on' => $closed, 'due_on' => $due, 'overdue' => $due < $today,
                'closed_on' => $closed, 'amount' => self::owed($bill)->decimal(), 'status' => CorporateChargeStatus::Unbilled->value,
                'open' => false, 'bill_id' => $bill->id, 'bill' => $month, 'bill_title' => $bill->description ?? 'Fatura '.$month,
                'billed_on' => null, 'entry_id' => null, 'installment_id' => null, 'entry_number' => null, 'opening_operation_id' => null,
                'remainder' => true,
            ];
        })->all());
    }

    /** @return Collection<int,\stdClass> */
    public function filtered(FinanceContext $context, ListCardChargesData $filters): Collection
    {
        if (! in_array($filters->status, ['', 'open'], true)) {
            return new Collection;
        }
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $date = $filters->dateType === 'due' ? 'bill.due_on' : 'bill.closed_on';

        return self::base($context, $filters->cardId ?? 0)
            ->when($filters->search !== '', fn (Builder $query) => $query->whereLike('bill.description', $needle))
            ->when($filters->reference !== null, fn (Builder $query) => $query->where('bill.reference_month', $filters->reference))
            ->when($filters->from !== null, fn (Builder $query) => $query->where($date, '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn (Builder $query) => $query->where($date, '<=', $filters->to?->toDateString()))
            ->when($filters->due !== '', fn (Builder $query) => $query
                ->where('bill.due_on', $filters->due === 'overdue' ? '<' : '>=', $context->today->toDateString()))->get();
    }

    public static function owed(\stdClass $bill): Money
    {
        return Money::of($bill->total)->minus(Money::of($bill->paid));
    }

    private static function base(FinanceContext $context, int $cardId): Builder
    {
        return DB::table('corporate_card_bills as bill')->where('bill.company_id', $context->companyId)->where('bill.card_id', $cardId)
            ->whereNull('bill.reopened_at')->whereRaw(CorporateChargeQuery::PAID.' < bill.total')
            ->orderBy('bill.due_on')->orderBy('bill.id')->select('bill.*')->selectRaw(CorporateChargeQuery::PAID.' as paid');
    }
}
