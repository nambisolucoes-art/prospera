<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Application\Data\Checks\ListChecksData;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Cheques do filtro. Cada um tem uma situação só, então os totais nunca contam o mesmo cheque duas vezes. */
final readonly class ListChecksQuery
{
    private const TOTALS = ['in_hand', 'deposited', 'issued', 'cleared'];

    public function __construct(private CheckSourceQuery $source, private CheckPresenter $presenter) {}

    /** @return array{rows:LengthAwarePaginator<array-key,array<string,mixed>>,totals:?array<string,array{amount:string,count:int}>} */
    public function execute(FinanceContext $context, ListChecksData $filters, bool $balances): array
    {
        $allowed = $this->presenter->allowed($context);
        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $this->ordered($context, $filters)->paginate($filters->perPage, CheckSourceQuery::columns())
            ->withQueryString()->through(fn (\stdClass $row): array => $this->presenter->row($row, $allowed));

        return ['rows' => $rows, 'totals' => $balances ? $this->totals($context, $filters) : null];
    }

    /** @return array<string,array{amount:string,count:int}> */
    public function totals(FinanceContext $context, ListChecksData $filters): array
    {
        $found = $this->filtered($context, $filters)->groupBy('checks.status')
            ->select('checks.status')->selectRaw('SUM(checks.amount) as amount, COUNT(*) as total')->get()->keyBy('status');

        return array_combine(self::TOTALS, array_map(static fn (string $status): array => [
            'amount' => Money::of($found->get($status)?->amount)->decimal(), 'count' => (int) $found->get($status)?->total,
        ], self::TOTALS));
    }

    public function ordered(FinanceContext $context, ListChecksData $filters): Builder
    {
        return $this->filtered($context, $filters)
            ->when($filters->sort !== '', fn (Builder $query) => $query->orderBy('checks.'.$filters->sort, $filters->direction))
            ->orderByDesc('checks.id');
    }

    private function filtered(FinanceContext $context, ListChecksData $filters): Builder
    {
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $date = 'checks.'.$filters->dateBy;

        return $this->source->execute($context->companyId)
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('checks.number', $needle)->orWhereLike('checks.holder', $needle)->orWhereLike('person.name', $needle)))
            ->when($filters->kind !== null, fn (Builder $query) => $query->where('checks.kind', $filters->kind?->value))
            ->when($filters->status !== null, fn (Builder $query) => $query->where('checks.status', $filters->status?->value))
            ->when($filters->bankId !== null, fn (Builder $query) => $query->where(DB::raw(CheckSourceQuery::BANK), $filters->bankId))
            ->when($filters->accountId !== null, fn (Builder $query) => $query->where(DB::raw(CheckSourceQuery::PLACE), $filters->accountId))
            ->when($filters->from !== null, fn (Builder $query) => $query->whereDate($date, '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn (Builder $query) => $query->whereDate($date, '<=', $filters->to?->toDateString()));
    }
}
