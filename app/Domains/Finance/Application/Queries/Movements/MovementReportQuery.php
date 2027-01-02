<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Movements;

use App\Domains\Finance\Application\Data\Movements\ListMovementsData;
use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Application\Queries\Statements\FinancialStatementQuery;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;

/** As operações da listagem vistas por conta, com os valores e saldos do extrato. */
final readonly class MovementReportQuery
{
    public function __construct(private FinancialStatementQuery $statement) {}

    /**
     * @param  list<array<string,mixed>>  $operations  Operações da listagem.
     * @return array{period:StatementFilterData,accounts:list<array<string,mixed>>,omitted:int}|null Nulo quando passa do limite de linhas.
     */
    public function execute(FinanceContext $context, ListMovementsData $filters, array $operations, int $limit): ?array
    {
        // Sem período na tela, vale o das próprias operações.
        $dates = [...array_column($operations, 'date'), $context->today->toDateString()];
        $period = StatementFilterData::fromInput([
            'from' => $filters->from?->toDateString() ?? min($dates), 'to' => $filters->to?->toDateString() ?? max($dates),
            'reversals' => $filters->withReversals ? '1' : '0', 'transfers' => '1',
        ], $context->today);
        $listed = array_flip(array_column($operations, 'id'));
        $accounts = [];
        $lines = 0;
        $omitted = 0;
        $found = DB::table('financial_accounts')->where('company_id', $context->companyId)->where('system_managed', false)
            ->when($filters->accountIds !== [], fn ($query) => $query->whereIn('id', $filters->accountIds))
            ->when(! $filters->withInactive, fn ($query) => $query->where('active', true))
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'active']);
        foreach ($found as $account) {
            $summary = $this->statement->summary((int) $account->id, $period);
            $lines += (int) $summary['visible'];
            if ($lines > $limit) {
                return null;
            }
            // O extrato não conhece a busca nem o tipo: ficam só as linhas das operações listadas e os estornos delas.
            $rows = array_values(array_filter(
                $this->statement->all($context, (int) $account->id, $period, $limit)['rows'],
                static fn (array $row): bool => isset($listed[$row['original_id'] ?? $row['operation_id']]),
            ));
            if ($rows !== [] || $filters->accountIds !== []) {
                $accounts[] = [
                    'name' => $account->name.($account->active ? '' : ' (inativa)'), 'opening' => $summary['opening'],
                    'closing' => $summary['closing'], 'rows' => $rows,
                    'hidden' => (int) $summary['visible'] + (int) $summary['hidden'] - count($rows),
                ];
            } else {
                $omitted++;
            }
        }

        return ['period' => $period, 'accounts' => $accounts, 'omitted' => $omitted];
    }
}
