<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Movements;

use App\Domains\Finance\Domain\Enums\OperationKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Ajustes por contagem válidos, na data ou depois dela, que um registro retroativo desatualiza. */
final readonly class LaterAdjustmentsQuery
{
    /**
     * @param  list<int>  $financialAccountIds
     * @return Collection<array-key,\stdClass>
     */
    public function execute(array $financialAccountIds, CarbonImmutable $from, ?int $exceptId = null): Collection
    {
        return DB::table('financial_operations')
            ->join('financial_movements', 'financial_movements.operation_id', '=', 'financial_operations.id')
            ->join('financial_accounts', 'financial_accounts.id', '=', 'financial_movements.financial_account_id')
            ->whereIn('financial_movements.financial_account_id', $financialAccountIds)
            ->where('financial_operations.kind', OperationKind::Adjustment->value)
            ->where('financial_operations.effective_on', '>=', $from->toDateString())
            ->where('financial_operations.id', '<>', $exceptId ?? 0)
            ->whereNotExists(fn ($query) => $query->from('financial_operations as reversals')
                ->whereColumn('reversals.reversal_of_id', 'financial_operations.id'))
            ->orderBy('financial_operations.effective_on')->orderBy('financial_operations.id')
            ->get(['financial_operations.id', 'financial_accounts.name', 'financial_operations.effective_on']);
    }
}
