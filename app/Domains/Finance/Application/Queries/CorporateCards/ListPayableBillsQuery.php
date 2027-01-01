<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;

/** Faturas e ciclos ainda sem fatura ao lado das contas a pagar. Têm total próprio: a despesa de cada compra já está nos lançamentos. */
final readonly class ListPayableBillsQuery
{
    private const LIMIT = 50;

    /** @return array{rows:list<array<string,mixed>>,count:int,total:?string} */
    public function execute(FinanceContext $context, ListEntriesData $filters, bool $showTotal): array
    {
        $today = $context->today->toDateString();
        // Competência, plano de contas, centro de custos e forma são da despesa, não da fatura.
        $applies = in_array($filters->status, ['', 'overdue', 'open', 'partial', 'settled', 'all'], true) && $filters->dateType === 'due'
            && $filters->competenceFrom === null && $filters->competenceTo === null && $filters->planId === null
            && $filters->centerId === null && $filters->paymentMethodId === null;
        if (! $applies) {
            return ['rows' => [], 'count' => 0, 'total' => null];
        }
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $query = ListCardBillsQuery::source($context->companyId)->whereNull('reopened_at')
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('card_name', $needle)->orWhereLike('description', $needle)))
            ->when($filters->status === '', fn (Builder $query) => $query
                ->where(fn (Builder $pending) => $pending->whereNull('bill_id')->orWhereColumn('paid', '<', 'total')))
            ->when($filters->status === 'overdue', fn (Builder $query) => $query->whereNotNull('bill_id')
                ->whereColumn('paid', '<', 'total')->where('due_on', '<', $today))
            ->when($filters->status === 'open', fn (Builder $query) => $query->where('paid', 0)->where('total', '>', 0))
            ->when($filters->status === 'partial', fn (Builder $query) => $query->where('paid', '>', 0)->whereColumn('paid', '<', 'total'))
            ->when($filters->status === 'settled', fn (Builder $query) => $query->whereNotNull('bill_id')
                ->whereColumn('paid', '>=', 'total'))
            ->when($filters->from !== null, fn (Builder $query) => $query->where('due_on', '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn (Builder $query) => $query->where('due_on', '<=', $filters->to?->toDateString()));
        $sums = (clone $query)->selectRaw('COUNT(*) as quantity, SUM(total - paid) as open')->first();

        return [
            'rows' => array_values($query->orderBy('due_on')->orderBy('card_name')->orderBy('bill_id')->limit(self::LIMIT)->get()
                ->map(static fn (\stdClass $row): array => ListCardBillsQuery::present($row, $today))->all()),
            'count' => (int) $sums?->quantity, 'total' => $showTotal ? Money::of($sums?->open)->decimal() : null,
        ];
    }
}
