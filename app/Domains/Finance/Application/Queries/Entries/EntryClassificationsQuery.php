<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Domains\Items\Domain\ValueObjects\CostCenterAllocation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Planos, centros e parâmetros usados para classificar um lançamento ou uma baixa. */
final readonly class EntryClassificationsQuery
{
    /**
     * @param  list<int>  $ids
     * @return Collection<array-key,\stdClass>
     */
    public function references(int $accountId, array $ids): Collection
    {
        return DB::table('item_financial_references')->where('account_id', $accountId)->whereIn('id', $ids)
            ->get(['id', 'kind', 'code', 'name', 'nature', 'result_classification', 'analytical', 'pass_through', 'active'])
            ->keyBy('id');
    }

    /** @return ?array{plan:Classification,own:?CostCenterAllocation} Nulo quando o parâmetro não está configurado. */
    public function parameter(int $accountId, FinancialParameterKey $key): ?array
    {
        $row = DB::table('financial_parameters as parameter')
            ->join('item_financial_references as plan', 'plan.id', '=', 'parameter.plan_id')
            ->where('parameter.account_id', $accountId)->where('parameter.parameter', $key->value)
            ->where('plan.active', true)->where('plan.analytical', true)
            ->whereIn('plan.result_classification', $key->classifications())
            ->first(['parameter.id', 'parameter.allocation_mode', 'plan.id as plan_id', 'plan.code', 'plan.name']);
        if ($row === null) {
            return null;
        }
        $points = $row->allocation_mode !== 'own' ? [] : DB::table('financial_parameter_allocations')
            ->where('financial_parameter_id', $row->id)->orderBy('center_id')->pluck('basis_points', 'center_id')
            ->map(intval(...))->all();

        return [
            'plan' => new Classification((int) $row->plan_id, $row->code, $row->name),
            'own' => $points === [] ? null : CostCenterAllocation::restore($points),
        ];
    }
}
