<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Statements;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Extrato de uma conta. O saldo acumulado vem de todos os movimentos; os filtros só escondem linhas depois. */
final readonly class FinancialStatementQuery
{
    /** @return array{rows:LengthAwarePaginator<array-key,array<string,mixed>>,days:array<string,array<string,string|int>>} */
    public function page(int $financialAccountId, StatementFilterData $filters, int $total): array
    {
        // Primeiro só os números das linhas da página; os detalhes vêm depois, para elas.
        $page = $this->visible($financialAccountId, $filters)->orderBy('movement.effective_on')->orderBy('movement.id')
            ->select('movement.id')->paginate($filters->perPage, total: $total)->withQueryString();
        $page->setCollection($this->detailed(DB::table('financial_movements as movement')
            ->whereIn('movement.id', collect($page->items())->pluck('id')))->get());
        $balances = $this->balances($financialAccountId, $page->items());
        $dates = collect($page->items())->map(fn ($row): string => substr((string) $row->effective_on, 0, 10))->unique();
        $counts = $this->visible($financialAccountId, $filters)->whereIn('movement.effective_on', $dates->all())
            ->groupBy('movement.effective_on')->get(['movement.effective_on', DB::raw('COUNT(*) as total')])
            ->mapWithKeys(fn ($row): array => [substr((string) $row->effective_on, 0, 10) => (int) $row->total]);
        $counterparties = $this->counterparties($financialAccountId, $page->items());

        // Baixas levam à parcela de origem. O estorno leva à da baixa que ele desfez.
        $origins = DB::table('financial_settlements as settlement')
            ->join('financial_settlement_installments as part', 'part.settlement_id', '=', 'settlement.id')
            ->whereIn('settlement.operation_id', collect($page->items())->pluck('operation_id'))
            ->groupBy('settlement.operation_id', 'settlement.direction')->orderByDesc(DB::raw('MIN(settlement.id)'))
            ->get(['settlement.operation_id', 'settlement.direction', DB::raw('MIN(part.installment_id) as installment_id')])
            ->keyBy('operation_id');

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $page->through(fn ($row): array => [
            ...$this->present($row, $balances, $counterparties), 'origin' => $origins->get($row->operation_id),
        ]);

        return [
            'rows' => $rows,
            'days' => collect($this->days($financialAccountId, array_values($dates->all())))
                ->map(fn (array $day, string $date): array => [
                    ...$day, 'count' => $counts[$date] ?? 0, 'hidden' => $day['movements'] - ($counts[$date] ?? 0),
                ])->all(),
        ];
    }

    /** @return array{rows:list<array<string,mixed>>,days:array<string,array{credits:string,debits:string,closing:string,movements:int}>} */
    public function all(int $financialAccountId, StatementFilterData $filters, int $limit): array
    {
        $found = $this->detailed($this->visible($financialAccountId, $filters))->limit($limit)->get();
        $balances = $this->balances($financialAccountId, array_values($found->all()));
        $counterparties = $this->counterparties($financialAccountId, array_values($found->all()));
        $rows = array_values($found->map(fn ($row): array => $this->present($row, $balances, $counterparties))->all());

        return ['rows' => $rows, 'days' => $this->days($financialAccountId, array_values(array_unique(array_column($rows, 'date'))))];
    }

    /** @return array<string,string|int> */
    public function summary(int $financialAccountId, StatementFilterData $filters): array
    {
        $from = $filters->from->toDateString();
        $to = $filters->to->toDateString();
        $real = DB::table('financial_daily_totals')->where('financial_account_id', $financialAccountId)
            ->where('effective_on', '<=', $to)
            ->selectRaw('SUM(CASE WHEN effective_on < ? THEN inflow + outflow ELSE 0 END) as opening', [$from])
            ->selectRaw('SUM(CASE WHEN effective_on >= ? THEN inflow ELSE 0 END) as credits', [$from])
            ->selectRaw('SUM(CASE WHEN effective_on >= ? THEN outflow ELSE 0 END) as debits', [$from])
            ->selectRaw('SUM(inflow + outflow) as closing')
            ->selectRaw('SUM(CASE WHEN effective_on >= ? THEN movements ELSE 0 END) as total', [$from])->first();
        $visible = $this->visible($financialAccountId, $filters)
            ->selectRaw('COUNT(*) as total, SUM(movement.amount) as amount')->first();

        return [
            'opening' => Money::of($real?->opening)->decimal(), 'credits' => Money::of($real?->credits)->decimal(),
            'debits' => Money::of($real?->debits)->decimal(), 'closing' => Money::of($real?->closing)->decimal(),
            'hidden' => (int) $real?->total - (int) $visible?->total, 'visible' => (int) $visible?->total,
            'visible_total' => Money::of($visible?->amount)->decimal(),
        ];
    }

    /**
     * Movimentado no período por forma de pagamento ou operação. Conta também o que os filtros escondem, e por isso
     * a soma fecha com os créditos e os débitos.
     *
     * @return list<array{label:string,amount:string}>
     */
    public function composition(int $financialAccountId, StatementFilterData $filters): array
    {
        $settlement = OperationKind::Settlement->value;
        $groups = DB::table('financial_movements as movement')
            ->join('financial_operations as operation', 'operation.id', '=', 'movement.operation_id')
            ->leftJoin('financial_settlement_payments as payment', fn (JoinClause $join) => $join
                ->on('payment.movement_id', '=', 'movement.id')->where('operation.kind', $settlement))
            ->where('movement.financial_account_id', $financialAccountId)
            ->whereBetween('movement.effective_on', [$filters->from->toDateString(), $filters->to->toDateString()])
            ->groupBy('operation.kind', 'payment.method_name')->orderBy('payment.method_name')->orderBy('operation.kind')
            ->select(['operation.kind', 'payment.method_name'])
            ->selectRaw('SUM(CASE WHEN movement.amount > 0 THEN movement.amount ELSE 0 END) as credits')
            ->selectRaw('SUM(CASE WHEN movement.amount < 0 THEN movement.amount ELSE 0 END) as debits')->get();
        $totals = [];
        foreach ($groups as $group) {
            $kind = OperationKind::from($group->kind)->label();
            $labels = $group->method_name === null ? [$kind.', entradas', $kind.', saídas']
                : ['Recebimentos em '.$group->method_name, 'Pagamentos em '.$group->method_name];
            foreach ([Money::of($group->credits), Money::of($group->debits)->negated()] as $side => $amount) {
                if (! $amount->isZero()) {
                    $totals[$labels[$side]] = ($totals[$labels[$side]] ?? Money::zero())->plus($amount);
                }
            }
        }

        return array_map(
            static fn (string $label, Money $amount): array => ['label' => $label, 'amount' => $amount->decimal()],
            array_keys($totals),
            array_values($totals),
        );
    }

    /** Movimentos do período que os filtros deixam à mostra, sem ordem nem detalhes. */
    private function visible(int $financialAccountId, StatementFilterData $filters): Builder
    {
        return DB::table('financial_movements as movement')
            ->where('movement.financial_account_id', $financialAccountId)
            ->whereBetween('movement.effective_on', [$filters->from->toDateString(), $filters->to->toDateString()])
            // O estorno tem a data da original, então esconder os dois nunca deixa meio par à mostra.
            ->when(! $filters->showReversals, fn (Builder $query) => $query->whereNull('movement.reverses_movement_id')
                ->whereNotExists(fn (Builder $reversal) => $reversal->from('financial_movements as reversal')
                    ->whereColumn('reversal.reverses_movement_id', 'movement.id')))
            ->when($filters->onlyTransfers, fn (Builder $query) => $query
                ->whereExists(fn (Builder $operation) => $operation->from('financial_operations as source')
                    ->leftJoin('financial_operations as undone', 'undone.id', '=', 'source.reversal_of_id')
                    ->whereColumn('source.id', 'movement.operation_id')
                    ->whereIn(DB::raw('COALESCE(undone.kind, source.kind)'), OperationKind::betweenAccounts())));
    }

    private function detailed(Builder $movements): Builder
    {
        return $movements
            ->join('financial_operations as operation', 'operation.id', '=', 'movement.operation_id')
            ->leftJoin('financial_operations as original', 'original.id', '=', 'operation.reversal_of_id')
            ->leftJoin('financial_operations as reversed', 'reversed.reversal_of_id', '=', 'operation.id')
            ->join('users', 'users.id', '=', 'operation.user_id')
            ->orderBy('movement.effective_on')->orderBy('movement.id')
            ->select([
                'movement.id', 'movement.operation_id', 'movement.effective_on', 'movement.amount',
                'movement.description as movement_description', 'movement.plan_code', 'movement.plan_name',
                'operation.kind', 'operation.number', 'operation.document_number', 'operation.description',
                'operation.reason', 'operation.created_at', 'operation.reversal_of_id', 'original.kind as original_kind',
                'original.number as original_number', 'reversed.number as reversed_by', 'users.name as user_name',
            ]);
    }

    /**
     * Saldo depois de cada linha, contando também os movimentos escondidos: o que veio antes da primeira linha,
     * mais o acumulado até a última.
     *
     * @param  array<array-key,mixed>  $rows
     * @return array<int,Money>
     */
    private function balances(int $financialAccountId, array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $first = (object) $rows[array_key_first($rows)];
        $last = (object) $rows[array_key_last($rows)];
        $movements = DB::table('financial_movements')->where('financial_account_id', $financialAccountId);
        // Dias inteiros saem dos totais; do dia da primeira linha, só o que veio antes dela.
        $before = Money::of(DB::table('financial_daily_totals')->where('financial_account_id', $financialAccountId)
            ->where('effective_on', '<', $first->effective_on)->sum(DB::raw('inflow + outflow')))
            ->plus(Money::of((clone $movements)->where('effective_on', $first->effective_on)
                ->where('id', '<', $first->id)->sum('amount')));

        $running = $movements->where('effective_on', '>=', $first->effective_on)->where('effective_on', '<=', $last->effective_on)
            ->whereRaw('(effective_on, id) >= (?, ?)', [$first->effective_on, $first->id])
            ->whereRaw('(effective_on, id) <= (?, ?)', [$last->effective_on, $last->id])
            ->select(['id', DB::raw('SUM(amount) OVER (ORDER BY effective_on, id) as total')]);

        return DB::query()->fromSub($running, 'running')->whereIn('id', array_column(array_map(fn ($row): array => (array) $row, $rows), 'id'))
            ->get()
            ->mapWithKeys(fn (\stdClass $row): array => [(int) $row->id => $before->plus(Money::of($row->total))])->all();
    }

    /**
     * @param  list<string>  $dates
     * @return array<string,array{credits:string,debits:string,closing:string,movements:int}>
     */
    private function days(int $financialAccountId, array $dates): array
    {
        if ($dates === []) {
            return [];
        }

        $closings = DB::table('financial_daily_totals')->where('financial_account_id', $financialAccountId)
            ->where('effective_on', '<=', max($dates))
            ->select(['effective_on', 'inflow as credits', 'outflow as debits', 'movements'])
            ->selectRaw('SUM(inflow + outflow) OVER (ORDER BY effective_on) as closing');

        return DB::query()->fromSub($closings, 'closings')->whereBetween('effective_on', [min($dates), max($dates)])->get()
            ->mapWithKeys(fn ($row): array => [substr((string) $row->effective_on, 0, 10) => [
                'credits' => Money::of($row->credits)->decimal(), 'debits' => Money::of($row->debits)->decimal(),
                'closing' => Money::of($row->closing)->decimal(), 'movements' => (int) $row->movements,
            ]])->all();
    }

    /**
     * Com quem foi cada operação: operadora do depósito, contraparte do título ou a outra conta, que na fatura é o banco ou o cartão.
     *
     * @param  array<array-key,mixed>  $rows
     * @return array<int,string>
     */
    private function counterparties(int $financialAccountId, array $rows): array
    {
        // O estorno tem a mesma contraparte da operação que ele desfez.
        $operations = array_values(array_unique(array_map(static function ($row): int {
            $values = (array) $row;

            return (int) ($values['reversal_of_id'] ?? $values['operation_id']);
        }, $rows)));
        if ($operations === []) {
            return [];
        }
        $other = DB::table('financial_movements as movement')
            ->join('financial_accounts as account', 'account.id', '=', 'movement.financial_account_id')
            ->join('financial_operations as operation', 'operation.id', '=', 'movement.operation_id')
            ->whereIn('operation.kind', [OperationKind::Transfer->value, OperationKind::CardBillPayment->value, OperationKind::CardCreditRefund->value])->whereIn('movement.operation_id', $operations)
            ->where('movement.financial_account_id', '<>', $financialAccountId)->select(['movement.operation_id', 'account.name']);
        $entries = DB::table('financial_settlements as settlement')
            ->join('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->join('people as person', 'person.id', '=', DB::raw('COALESCE(customers.person_id, suppliers.person_id)'))
            ->whereIn('settlement.operation_id', $operations)->select(['settlement.operation_id', 'person.name']);
        $deposits = DB::table('card_clearings')->whereIn('operation_id', $operations)->select(['operation_id', 'operator_name as name']);

        // O depósito também quita a taxa da operadora, então ele prevalece sobre os títulos.
        $names = [];
        foreach ([$other, $entries, $deposits] as $source) {
            $names = $source->orderBy('name')->get()->groupBy('operation_id')
                ->map(fn ($found): string => $found->pluck('name')->unique()->implode(', '))->all() + $names;
        }

        return $names;
    }

    /**
     * @param  array<int,Money>  $balances
     * @param  array<int,string>  $counterparties
     * @return array<string,mixed>
     */
    private function present(object $row, array $balances, array $counterparties): array
    {
        $values = (array) $row;
        $date = substr((string) $values['effective_on'], 0, 10);
        $registered = substr((string) $values['created_at'], 0, 10);
        $kind = OperationKind::from($values['original_kind'] ?? $values['kind']);

        return [
            'id' => (int) $values['id'], 'operation_id' => (int) $values['operation_id'], 'date' => $date,
            'original_id' => $values['reversal_of_id'] === null ? null : (int) $values['reversal_of_id'],
            'kind' => $kind->value,
            'type' => $values['reversal_of_id'] === null ? $kind->label() : 'Estorno de '.mb_strtolower($kind->label()),
            'number' => (int) $values['number'], 'original_number' => $values['original_number'],
            'reversed_by' => $values['reversed_by'], 'document' => $values['document_number'],
            'description' => $values['movement_description'] ?? $values['description'], 'reason' => $values['reason'],
            'plan' => $values['plan_code'] === null ? null : $values['plan_code'].' '.$values['plan_name'],
            'user' => $values['user_name'], 'registered_on' => $registered === $date ? null : $registered,
            'amount' => Money::of($values['amount'])->decimal(), 'balance' => $balances[(int) $values['id']]->decimal(),
            'counterparty' => $counterparties[(int) ($values['reversal_of_id'] ?? $values['operation_id'])] ?? null,
        ];
    }
}
