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

    private const PENDING = '(bill_id IS NULL OR paid < total)';

    /** @return array{rows:list<array<string,mixed>>,count:int,pending:int,total:?string} */
    public function execute(FinanceContext $context, ListEntriesData $filters, bool $showTotal, ?int $limit = self::LIMIT): array
    {
        $today = $context->today->toDateString();
        // Competência, plano de contas, centro de custos e forma são da despesa, não da fatura.
        $applies = $filters->statuses !== ['canceled'] && $filters->dateType === 'due'
            && ! $filters->restrictsToInstallments();
        if (! $applies) {
            return ['rows' => [], 'count' => 0, 'pending' => 0, 'total' => null];
        }
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $query = ListCardBillsQuery::source($context->companyId)->whereNull('reopened_at')
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('card_name', $needle)->orWhereLike('description', $needle)))
            ->when($filters->statuses !== [], fn (Builder $query) => $query->where(function (Builder $match) use ($filters): void {
                foreach (array_diff($filters->statuses, ['canceled']) as $status) {
                    $match->orWhere(fn (Builder $one) => self::situation($one, $status));
                }
            }))
            ->when($filters->due !== '', fn (Builder $query) => $query->whereRaw(self::PENDING)
                ->where('due_on', $filters->due === 'overdue' ? '<' : '>=', $today))
            ->when($filters->from !== null, fn (Builder $query) => $query->where('due_on', '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn (Builder $query) => $query->where('due_on', '<=', $filters->to?->toDateString()));
        $sums = (clone $query)->selectRaw('COUNT(*) as quantity, SUM(CASE WHEN '.self::PENDING.' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN '.self::PENDING.' THEN total - paid ELSE 0 END) as open')->first();

        return [
            'rows' => array_values($query
                // Com limite, as pagas mais antigas não podem tirar da tela as que faltam pagar.
                ->when($limit !== null, fn (Builder $page) => $page->orderByRaw('CASE WHEN '.self::PENDING.' THEN 0 ELSE 1 END, changed_at DESC'))
                ->orderBy('due_on')->orderBy('card_name')->orderBy('bill_id')
                ->when($limit !== null, fn (Builder $page) => $page->limit((int) $limit))->get()
                ->map(static fn (\stdClass $row): array => ListCardBillsQuery::present($row, $today))->all()),
            'count' => (int) $sums?->quantity, 'pending' => (int) $sums?->pending, 'total' => $showTotal ? Money::of($sums?->open)->decimal() : null,
        ];
    }

    /** As mesmas situações das parcelas. Ciclo ainda sem fatura conta como em aberto. */
    private static function situation(Builder $query, string $status): Builder
    {
        if ($status === 'settled') {
            return $query->whereNotNull('bill_id')->whereColumn('paid', '>=', 'total');
        }
        $bill = static fn (Builder $one): Builder => $one->whereNotNull('bill_id')->whereColumn('paid', '<', 'total')
            ->where('paid', $status === 'partial' ? '>' : '=', 0);

        return $status === 'open' ? $query->where(fn (Builder $open) => $open->whereNull('bill_id')->orWhere($bill)) : $query->where($bill);
    }
}
