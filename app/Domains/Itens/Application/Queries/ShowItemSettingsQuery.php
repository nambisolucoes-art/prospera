<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Itens\Domain\Models\CompanyItem;
use Illuminate\Support\Facades\DB;

final readonly class ShowItemSettingsQuery
{
    /** @return array<string,mixed> */
    public function execute(CompanyItem $item): array
    {
        $scope = ['account_id' => $item->account_id, 'company_id' => $item->company_id, 'company_item_id' => $item->id];
        $rates = DB::table('company_item_allocations')->where($scope)->orderBy('center_id')->get()->groupBy('kind');
        $format = fn (string $kind) => $rates->get($kind, collect())->map(fn ($row) => [
            'center_id' => (int) $row->center_id,
            'percent' => (string) ($row->basis_points / 100),
        ])->values()->all();

        return [
            ...$item->only([
                'id', 'code', 'sale_price', 'reference_cost', 'active', 'revenue', 'expense', 'controls_stock',
                'revenue_plan_id', 'expense_plan_id',
            ]),
            'revenue_allocation' => $format('revenue'),
            'expense_allocation' => $format('expense'),
            'establishment_ids' => DB::table('company_item_establishments')
                ->where($scope)->orderBy('establishment_id')->pluck('establishment_id')->map(intval(...))->all(),
        ];
    }
}
