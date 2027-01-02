<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Statements;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Application\Queries\Checks\OperationChecksQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchCounterpartiesQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Extrato de uma conta. Baixa e estorno escondidos saem juntos do saldo por linha e dos totais: têm a mesma data e se
 * anulam, então o saldo do dia não muda e as linhas à mostra fecham com ele. O filtro de movimentações entre contas só
 * esconde linhas, e o saldo continua sendo o real da conta.
 */
final readonly class FinancialStatementQuery
{
    public function __construct(private SearchCounterpartiesQuery $people, private OperationChecksQuery $checks) {}

    /** @return array{rows:LengthAwarePaginator<array-key,array<string,mixed>>,days:array<string,array<string,string|int|null>>} */
    public function page(FinanceContext $context, int $financialAccountId, StatementFilterData $filters, int $total): array
    {
        // Primeiro só os números das linhas da página; os detalhes vêm depois, para elas.
        $page = $this->visible($financialAccountId, $filters)->orderBy('movement.effective_on')->orderBy('movement.id')
            ->select('movement.id')->paginate($filters->perPage, total: $total)->withQueryString();
        $page->setCollection($this->detailed(DB::table('financial_movements as movement')
            ->whereIn('movement.id', collect($page->items())->pluck('id')))->get());
        $balances = $this->balances($financialAccountId, $page->items(), $filters->showReversals);
        $dates = collect($page->items())->map(fn ($row): string => substr((string) $row->effective_on, 0, 10))->unique();
        $counts = $this->visible($financialAccountId, $filters)->whereIn('movement.effective_on', $dates->all())
            ->groupBy('movement.effective_on')->get(['movement.effective_on', DB::raw('COUNT(*) as total'), DB::raw('MIN(movement.id) as first'), DB::raw('MAX(movement.id) as last')])
            ->keyBy(fn ($row): string => substr((string) $row->effective_on, 0, 10));
        $counterparties = $this->counterparties($context, $financialAccountId, $page->items());
        $documents = $this->documents($context, $page->items());

        // Baixas levam à parcela de origem. O estorno leva à da baixa que ele desfez.
        $origins = DB::table('financial_settlements as settlement')
            ->join('financial_settlement_installments as part', 'part.settlement_id', '=', 'settlement.id')
            ->whereIn('settlement.operation_id', collect($page->items())->pluck('operation_id'))
            ->groupBy('settlement.operation_id', 'settlement.direction')->orderByDesc(DB::raw('MIN(settlement.id)'))
            ->get(['settlement.operation_id', 'settlement.direction', DB::raw('MIN(part.installment_id) as installment_id')])
            ->keyBy('operation_id');

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $page->through(fn ($row): array => [
            ...$this->present($row, $balances, $counterparties, $documents), 'origin' => $origins->get($row->operation_id),
        ]);

        return [
            'rows' => $rows,
            'days' => collect($this->days($financialAccountId, array_values($dates->all())))
                ->map(fn (array $day, string $date): array => [
                    ...$day, 'count' => (int) $counts->get($date)?->total, 'hidden' => $day['movements'] - (int) $counts->get($date)?->total,
                    // Primeira e última linha do dia, para a tela saber quando ele segue em outra página.
                    'first' => $counts->get($date)?->first, 'last' => $counts->get($date)?->last,
                ])->all(),
        ];
    }

    /** @return array{rows:list<array<string,mixed>>,days:array<string,array{credits:string,debits:string,closing:string,movements:int}>} */
    public function all(FinanceContext $context, int $financialAccountId, StatementFilterData $filters, int $limit): array
    {
        $found = $this->detailed($this->visible($financialAccountId, $filters))->limit($limit)->get();
        $balances = $this->balances($financialAccountId, array_values($found->all()), $filters->showReversals);
        $counterparties = $this->counterparties($context, $financialAccountId, array_values($found->all()));
        $documents = $this->documents($context, array_values($found->all()));
        $rows = array_values($found->map(fn ($row): array => $this->present($row, $balances, $counterparties, $documents))->all());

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
        // Cada estorno escondido tira o próprio valor de um lado e o da baixa do outro.
        $undone = $filters->showReversals ? null : DB::table('financial_movements')->where('financial_account_id', $financialAccountId)
            ->whereBetween('effective_on', [$from, $to])->whereNotNull('reverses_movement_id')
            ->selectRaw('COUNT(*) as total, SUM(ABS(amount)) as amount')->first();
        $reversed = 2 * (int) $undone?->total;

        return [
            'opening' => Money::of($real?->opening)->decimal(), 'credits' => Money::of($real?->credits)->minus(Money::of($undone?->amount))->decimal(),
            'debits' => Money::of($real?->debits)->plus(Money::of($undone?->amount))->decimal(), 'closing' => Money::of($real?->closing)->decimal(),
            'reversed' => $reversed, 'hidden' => (int) $real?->total - $reversed - (int) $visible?->total, 'visible' => (int) $visible?->total,
            'visible_total' => Money::of($visible?->amount)->decimal(),
        ];
    }

    /**
     * Movimentado no período por forma de pagamento ou operação. Segue os totais do resumo, e por isso a soma fecha com
     * os créditos e os débitos.
     *
     * @return list<array{label:string,amount:string}>
     */
    public function composition(int $financialAccountId, StatementFilterData $filters, FinancialAccountNature $nature): array
    {
        $settlement = OperationKind::Settlement->value;
        $groups = DB::table('financial_movements as movement')
            ->join('financial_operations as operation', 'operation.id', '=', 'movement.operation_id')
            ->leftJoin('financial_settlement_payments as payment', fn (JoinClause $join) => $join
                ->on('payment.movement_id', '=', 'movement.id')->where('operation.kind', $settlement))
            ->where('movement.financial_account_id', $financialAccountId)
            ->whereBetween('movement.effective_on', [$filters->from->toDateString(), $filters->to->toDateString()])
            ->when(! $filters->showReversals, self::standing(...))
            ->groupBy('operation.kind', 'payment.method_name')->orderBy('payment.method_name')->orderBy('operation.kind')
            ->select(['operation.kind', 'payment.method_name'])
            ->selectRaw('SUM(CASE WHEN movement.amount > 0 THEN movement.amount ELSE 0 END) as credits')
            ->selectRaw('SUM(CASE WHEN movement.amount < 0 THEN movement.amount ELSE 0 END) as debits')->get();
        [$into, $out] = $nature->settlementWords();
        $totals = [];
        foreach ($groups as $group) {
            $kind = OperationKind::from($group->kind)->label();
            $labels = $group->method_name === null ? [$kind.', entradas', $kind.', saídas']
                : [$into.' em '.$group->method_name, $out.' em '.$group->method_name];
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
            ->when(! $filters->showReversals, self::standing(...))
            ->when($filters->onlyTransfers, fn (Builder $query) => $query
                ->whereExists(fn (Builder $operation) => $operation->from('financial_operations as source')
                    ->leftJoin('financial_operations as undone', 'undone.id', '=', 'source.reversal_of_id')
                    ->whereColumn('source.id', 'movement.operation_id')
                    ->whereIn(DB::raw('COALESCE(undone.kind, source.kind)'), OperationKind::betweenAccounts())));
    }

    /** Só o que não foi estornado. O estorno tem a data da original, então nunca sobra meio par. */
    private static function standing(Builder $movements): Builder
    {
        return $movements->whereNull('movement.reverses_movement_id')
            ->whereNotExists(fn (Builder $reversal) => $reversal->from('financial_movements as reversal')
                ->whereColumn('reversal.reverses_movement_id', 'movement.id'));
    }

    private function detailed(Builder $movements): Builder
    {
        return $movements
            ->join('financial_operations as operation', 'operation.id', '=', 'movement.operation_id')
            ->leftJoin('financial_operations as original', 'original.id', '=', 'operation.reversal_of_id')
            ->leftJoin('financial_operations as reversed', 'reversed.reversal_of_id', '=', 'operation.id')
            // O estorno mostra a forma da baixa que ele desfez.
            ->leftJoin('financial_settlement_payments as payment', 'payment.movement_id', '=', DB::raw('COALESCE(movement.reverses_movement_id, movement.id)'))
            ->join('users', 'users.id', '=', 'operation.user_id')
            ->orderBy('movement.effective_on')->orderBy('movement.id')
            ->select([
                'movement.id', 'movement.operation_id', 'movement.effective_on', 'movement.amount',
                'movement.description as movement_description', 'movement.plan_code', 'movement.plan_name',
                'operation.kind', 'operation.number', 'operation.document_number', 'operation.description',
                'operation.reason', 'operation.created_at', 'operation.reversal_of_id', 'original.kind as original_kind',
                'original.number as original_number', 'reversed.number as reversed_by', 'users.name as user_name',
                'payment.method_name',
            ]);
    }

    /**
     * Saldo depois de cada linha: o que veio antes da primeira, mais o acumulado até a última. Com os estornos à mostra,
     * conta todos os movimentos. Sem eles, deixa de fora os pares que se anulam.
     *
     * @param  array<array-key,mixed>  $rows
     * @return array<int,Money>
     */
    private function balances(int $financialAccountId, array $rows, bool $showReversals): array
    {
        if ($rows === []) {
            return [];
        }
        $first = (object) $rows[array_key_first($rows)];
        $last = (object) $rows[array_key_last($rows)];
        $movements = DB::table('financial_movements as movement')->where('movement.financial_account_id', $financialAccountId)
            ->when(! $showReversals, self::standing(...));
        // Dias inteiros saem dos totais; do dia da primeira linha, só o que veio antes dela.
        $before = Money::of(DB::table('financial_daily_totals')->where('financial_account_id', $financialAccountId)
            ->where('effective_on', '<', $first->effective_on)->sum(DB::raw('inflow + outflow')))
            ->plus(Money::of((clone $movements)->where('movement.effective_on', $first->effective_on)
                ->where('movement.id', '<', $first->id)->sum('movement.amount')));

        $running = $movements->where('movement.effective_on', '>=', $first->effective_on)->where('movement.effective_on', '<=', $last->effective_on)
            ->whereRaw('(movement.effective_on, movement.id) >= (?, ?)', [$first->effective_on, $first->id])
            ->whereRaw('(movement.effective_on, movement.id) <= (?, ?)', [$last->effective_on, $last->id])
            ->select(['movement.id', DB::raw('SUM(movement.amount) OVER (ORDER BY movement.effective_on, movement.id) as total')]);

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
    private function counterparties(FinanceContext $context, int $financialAccountId, array $rows): array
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

        // Depósito e compensação levam o nome de quem está no título que o cheque quitou.
        return array_map(static fn (array $title): string => $title['name'], $this->checks->titles($context->companyId, $operations)) + $names;
    }

    /**
     * CPF ou CNPJ da contraparte de cada baixa, mascarado para quem não consulta o cadastro.
     *
     * @param  array<array-key,mixed>  $rows
     * @return array<int,string>
     */
    private function documents(FinanceContext $context, array $rows): array
    {
        $operations = array_values(array_unique(array_map(static function ($row): int {
            $values = (array) $row;

            return (int) ($values['reversal_of_id'] ?? $values['operation_id']);
        }, array_filter($rows, static fn ($row): bool => ((array) $row)['method_name'] !== null))));
        if ($operations === []) {
            return [];
        }
        $found = DB::table('financial_settlements as settlement')
            ->join('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->join('people as person', 'person.id', '=', DB::raw('COALESCE(customers.person_id, suppliers.person_id)'))
            ->whereIn('settlement.operation_id', $operations)->whereNotNull('person.document')
            ->distinct()->get(['settlement.operation_id', 'settlement.direction', 'person.document'])->groupBy('operation_id');
        $complete = [];
        $documents = [];
        foreach ($found as $operation => $people) {
            $person = $people->first();
            // A baixa em lote de várias pessoas mostra só os nomes.
            if ($person === null || $people->count() > 1) {
                continue;
            }
            $direction = EntryDirection::from($person->direction);
            $complete[$direction->value] ??= $this->people->complete($context, $direction);
            $documents[(int) $operation] = (string) ($complete[$direction->value]
                ? SearchCounterpartiesQuery::format($person->document) : SearchCounterpartiesQuery::mask($person->document));
        }

        return array_filter($documents);
    }

    /**
     * @param  array<int,Money>  $balances
     * @param  array<int,string>  $counterparties
     * @param  array<int,string>  $documents
     * @return array<string,mixed>
     */
    private function present(object $row, array $balances, array $counterparties, array $documents): array
    {
        $values = (array) $row;
        $date = substr((string) $values['effective_on'], 0, 10);
        $registered = substr((string) $values['created_at'], 0, 10);
        $kind = OperationKind::from($values['original_kind'] ?? $values['kind']);
        $operation = (int) ($values['reversal_of_id'] ?? $values['operation_id']);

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
            'counterparty' => $counterparties[$operation] ?? null, 'tax_document' => $documents[$operation] ?? null,
            'method' => $values['method_name'],
        ];
    }
}
