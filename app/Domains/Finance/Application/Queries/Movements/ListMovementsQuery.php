<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Movements;

use App\Domains\Finance\Application\Data\Movements\ListMovementsData;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Movimentações entre contas. Sem ver saldo, lançamento para saldo não entra: numa conta nova, ele é o próprio saldo. */
final readonly class ListMovementsQuery
{
    /** @return LengthAwarePaginator<array-key,array<string,mixed>> */
    public function execute(
        FinanceContext $context,
        ListMovementsData $filters,
        bool $balanceVisible,
        ?int $operationId = null,
    ): LengthAwarePaginator {
        // Primeiro só os números das operações da página; os detalhes vêm depois, para elas.
        $page = $this->matching($context, $filters, $balanceVisible)
            ->when($operationId !== null, fn (Builder $query) => $query->where('operation.id', $operationId))
            ->paginate($filters->perPage)->withQueryString();
        $page->setCollection(collect($this->detailed(collect($page->items())->pluck('id')->all(), $balanceVisible)));

        return $page;
    }

    /** @return list<array<string,mixed>> */
    public function all(FinanceContext $context, ListMovementsData $filters, bool $balanceVisible, int $limit): array
    {
        $ids = $this->matching($context, $filters, $balanceVisible)->limit($limit)->pluck('id')->all();

        return $this->detailed($ids, $balanceVisible);
    }

    /** Operações dos filtros, da mais recente para a mais antiga, só com o número interno. */
    private function matching(FinanceContext $context, ListMovementsData $filters, bool $balanceVisible): Builder
    {
        $kinds = $balanceVisible ? OperationKind::betweenAccounts() : [OperationKind::Transfer->value];
        $accounts = DB::table('financial_accounts')->where('company_id', $context->companyId)
            ->when($filters->accountIds !== [], fn ($query) => $query->whereIn('id', $filters->accountIds))
            ->when(! $filters->withInactive, fn ($query) => $query->where('active', true))->select('id');

        return DB::table('financial_operations as operation')
            ->where('operation.company_id', $context->companyId)
            ->whereIn('operation.kind', match ($filters->kind) {
                '' => $kinds,
                OperationKind::BalanceEntry->value => array_intersect($kinds, OperationKind::balanceEntries()),
                default => [OperationKind::Transfer->value],
            })
            ->when($filters->from !== null, fn ($query) => $query
                ->where('operation.effective_on', '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn ($query) => $query
                ->where('operation.effective_on', '<=', $filters->to?->toDateString()))
            ->when($filters->accountIds !== [] || ! $filters->withInactive, fn ($query) => $query->where(fn ($match) => $match
                ->whereExists(fn ($movement) => $movement->from('financial_movements')
                    ->whereColumn('financial_movements.operation_id', 'operation.id')
                    ->whereIn('financial_movements.financial_account_id', $accounts))
                ->orWhereExists(fn ($account) => $account->from('financial_accounts')
                    ->whereColumn('financial_accounts.opening_operation_id', 'operation.id')
                    ->whereIn('financial_accounts.id', $accounts))))
            ->when(! $filters->withReversals, fn ($query) => $query->whereNotExists(fn ($reversal) => $reversal
                ->from('financial_operations as reversal')->whereColumn('reversal.reversal_of_id', 'operation.id')))
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('operation.description', $filters->needle())
                ->orWhereLike('operation.document_number', $filters->needle())
                ->orWhereLike('operation.reason', $filters->needle())
                ->when(ctype_digit($filters->search), fn ($number) => $number
                    ->orWhere('operation.number', (int) $filters->search))))
            ->orderByDesc('operation.effective_on')->orderByDesc('operation.id')
            ->select(['operation.id']);
    }

    /**
     * @param  array<array-key,mixed>  $ids
     * @return list<array<string,mixed>>
     */
    private function detailed(array $ids, bool $balanceVisible): array
    {
        $rows = DB::table('financial_operations as operation')
            ->leftJoin('financial_operations as reversal', 'reversal.reversal_of_id', '=', 'operation.id')
            ->leftJoin('users as reverser', 'reverser.id', '=', 'reversal.user_id')
            ->leftJoin('financial_operations as replaced', 'replaced.id', '=', 'operation.replaces_operation_id')
            ->leftJoin('financial_operations as replacement', 'replacement.replaces_operation_id', '=', 'operation.id')
            ->join('users', 'users.id', '=', 'operation.user_id')
            ->whereIn('operation.id', $ids)
            ->orderByDesc('operation.effective_on')->orderByDesc('operation.id')
            ->select([
                'operation.*', 'users.name as user_name', 'replaced.number as replaces_number',
                'replacement.number as replaced_by', 'reversal.number as reversed_by',
                'reversal.reason as reversal_reason', 'reversal.created_at as reversed_at',
                'reverser.name as reversed_by_user',
            ])->get();
        $movements = DB::table('financial_movements as movement')
            ->join('financial_accounts as account', 'account.id', '=', 'movement.financial_account_id')
            ->whereIn('movement.operation_id', $ids)->orderBy('movement.position')
            ->get(['movement.operation_id', 'movement.financial_account_id', 'movement.amount', 'account.name'])
            ->groupBy('operation_id');
        $outdated = $this->outdated($rows);
        $empty = DB::table('financial_accounts')->whereIn('opening_operation_id', $ids)->pluck('name', 'opening_operation_id');

        return array_values($rows->map(fn (stdClass $row): array => $this->present($row, $movements, $empty, $outdated, $balanceVisible))->all());
    }

    /**
     * Contagens cujo saldo conferido mudou depois: há registro posterior com data até a da contagem. Uma consulta por
     * contagem da página, com os valores à mão, para o banco escolher o índice certo.
     *
     * @param  Collection<array-key,mixed>  $rows
     * @return array<int,true>
     */
    private function outdated(Collection $rows): array
    {
        $changed = [];
        foreach ($rows as $row) {
            if ($row->kind !== OperationKind::Adjustment->value || $row->reversed_by !== null) {
                continue;
            }
            $account = DB::table('financial_movements')->where('operation_id', $row->id)->value('financial_account_id');
            $later = DB::table('financial_movements')->where('financial_account_id', $account)
                ->where('operation_id', '>', $row->id)->where('effective_on', '<=', $row->effective_on)->sum('amount');
            if (! Money::of($later)->isZero()) {
                $changed[(int) $row->id] = true;
            }
        }

        return $changed;
    }

    /**
     * @param  Collection<array-key,Collection<int,stdClass>>  $movements
     * @param  Collection<array-key,mixed>  $empty
     * @param  array<int,true>  $outdated
     * @return array<string,mixed>
     */
    private function present(stdClass $row, Collection $movements, Collection $empty, array $outdated, bool $balanceVisible): array
    {
        $lines = $movements->get($row->id, collect());
        $kind = OperationKind::from($row->kind);
        $source = $kind === OperationKind::Transfer ? $lines->first() : null;
        $target = $lines->last();
        $amount = Money::of($target?->amount);

        return [
            'id' => $row->id, 'number' => $row->number, 'kind' => $row->kind, 'type' => $kind->label(),
            'date' => substr((string) $row->effective_on, 0, 10),
            'source' => $source?->name, 'source_id' => $source?->financial_account_id,
            'target' => $target->name ?? $empty->get($row->id) ?? 'Conta com saldo inicial zero',
            'target_id' => $target?->financial_account_id,
            'document' => $row->document_number, 'description' => $row->description, 'reason' => $row->reason,
            'direction' => $kind === OperationKind::Transfer ? null : ($amount->isNegative() ? 'debit' : 'credit'),
            'amount' => $amount->decimal(),
            'counted' => $balanceVisible && $row->counted_balance !== null
                ? Money::of($row->counted_balance)->decimal() : null,
            'computed' => $balanceVisible && $row->computed_balance !== null
                ? Money::of($row->computed_balance)->decimal() : null,
            'outdated' => isset($outdated[$row->id]),
            'replaces' => $row->replaces_number, 'replaced_by' => $row->replaced_by,
            'user' => $row->user_name, 'registered_at' => $row->created_at,
            'reversed' => $row->reversed_by !== null, 'reversal_reason' => $row->reversal_reason,
            'reversed_at' => $row->reversed_at, 'reversed_by' => $row->reversed_by_user,
        ];
    }
}
