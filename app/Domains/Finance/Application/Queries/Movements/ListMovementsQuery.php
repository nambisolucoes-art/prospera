<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Movements;

use App\Domains\Finance\Application\Data\Movements\ListMovementsData;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Movimentações entre contas. Sem ver saldo, saldo inicial e ajuste não entram: a abertura é o próprio saldo. */
final readonly class ListMovementsQuery
{
    /** @return LengthAwarePaginator<array-key,array<string,mixed>> */
    public function execute(
        FinanceContext $context,
        ListMovementsData $filters,
        bool $balanceVisible,
        ?int $operationId = null,
    ): LengthAwarePaginator {
        $kinds = $balanceVisible ? OperationKind::betweenAccounts() : [OperationKind::Transfer->value];
        // Primeiro só os números das operações da página; os detalhes vêm depois, para elas.
        $page = DB::table('financial_operations as operation')
            ->where('operation.company_id', $context->companyId)
            ->whereIn('operation.kind', $filters->kind === '' ? $kinds : array_intersect($kinds, [$filters->kind]))
            ->when($filters->from !== null, fn ($query) => $query
                ->where('operation.effective_on', '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn ($query) => $query
                ->where('operation.effective_on', '<=', $filters->to?->toDateString()))
            ->when($filters->financialAccountId !== null, fn ($query) => $query->where(fn ($match) => $match
                ->whereExists(fn ($movement) => $movement->from('financial_movements')
                    ->whereColumn('financial_movements.operation_id', 'operation.id')
                    ->where('financial_movements.financial_account_id', $filters->financialAccountId))
                ->orWhereExists(fn ($account) => $account->from('financial_accounts')
                    ->whereColumn('financial_accounts.opening_operation_id', 'operation.id')
                    ->where('financial_accounts.id', $filters->financialAccountId))))
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('operation.description', $filters->needle())
                ->orWhereLike('operation.document_number', $filters->needle())
                ->orWhereLike('operation.reason', $filters->needle())
                ->when(ctype_digit($filters->search), fn ($number) => $number
                    ->orWhere('operation.number', (int) $filters->search))))
            ->when($operationId !== null, fn ($query) => $query->where('operation.id', $operationId))
            ->orderByDesc('operation.effective_on')->orderByDesc('operation.id')
            ->select(['operation.id'])
            ->paginate($filters->perPage)->withQueryString();
        $page->setCollection(DB::table('financial_operations as operation')
            ->leftJoin('financial_operations as reversal', 'reversal.reversal_of_id', '=', 'operation.id')
            ->leftJoin('users as reverser', 'reverser.id', '=', 'reversal.user_id')
            ->leftJoin('financial_operations as replaced', 'replaced.id', '=', 'operation.replaces_operation_id')
            ->leftJoin('financial_operations as replacement', 'replacement.replaces_operation_id', '=', 'operation.id')
            ->join('users', 'users.id', '=', 'operation.user_id')
            ->whereIn('operation.id', collect($page->items())->pluck('id'))
            ->orderByDesc('operation.effective_on')->orderByDesc('operation.id')
            ->select([
                'operation.*', 'users.name as user_name', 'replaced.number as replaces_number',
                'replacement.number as replaced_by', 'reversal.number as reversed_by',
                'reversal.reason as reversal_reason', 'reversal.created_at as reversed_at',
                'reverser.name as reversed_by_user',
            ])->get());

        $ids = collect($page->items())->pluck('id')->all();
        $movements = DB::table('financial_movements as movement')
            ->join('financial_accounts as account', 'account.id', '=', 'movement.financial_account_id')
            ->whereIn('movement.operation_id', $ids)->orderBy('movement.position')
            ->get(['movement.operation_id', 'movement.financial_account_id', 'movement.amount', 'account.name'])
            ->groupBy('operation_id');
        $outdated = $this->outdated(collect($page->items()));
        $empty = DB::table('financial_accounts')->whereIn('opening_operation_id', $ids)->pluck('name', 'opening_operation_id');

        return $page->through(fn (stdClass $row): array => $this->present($row, $movements, $empty, $outdated, $balanceVisible));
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
