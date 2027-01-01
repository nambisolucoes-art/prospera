<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Parameters;

use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use Illuminate\Support\Facades\DB;

final readonly class ListFinancialParametersQuery
{
    /** @return array<string,mixed> */
    public function execute(int $accountId): array
    {
        $saved = DB::table('financial_parameters')->where('account_id', $accountId)->get()->keyBy('parameter');
        $rates = DB::table('financial_parameter_allocations')->where('account_id', $accountId)->orderBy('center_id')
            ->get()->groupBy('financial_parameter_id');
        $references = DB::table('item_financial_references')->where('account_id', $accountId)
            ->where('analytical', true)->where('active', true)->where('pass_through', false)
            ->where(fn ($query) => $query->where('kind', 'center')->orWhereNotNull('result_classification'))
            ->orderBy('code')->get(['id', 'name', 'code', 'kind', 'result_classification', 'active']);

        return [
            'parameters' => array_map(function (FinancialParameterKey $key) use ($saved, $rates): array {
                $row = $saved->get($key->value);

                return [
                    'key' => $key->value,
                    'label' => $key->label(),
                    'group' => $key->group(),
                    'classifications' => $key->classifications(),
                    'own_allocation' => $key->acceptsOwnAllocation(),
                    'plan_id' => $row?->plan_id,
                    'allocation_mode' => $row->allocation_mode ?? 'inherit',
                    'allocation' => $row === null ? [] : $rates->get($row->id, collect())
                        ->map(fn ($rate): array => [
                            'center_id' => $rate->center_id,
                            'percent' => number_format($rate->basis_points / 100, 2, '.', ''),
                        ])->values()->all(),
                ];
            }, FinancialParameterKey::cases()),
            'references' => $references->all(),
        ];
    }
}
