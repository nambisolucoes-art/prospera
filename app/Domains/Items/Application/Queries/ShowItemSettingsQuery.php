<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Domain\Models\Item;
use Illuminate\Support\Facades\DB;

final readonly class ShowItemSettingsQuery
{
    /** @return array<string,mixed> */
    public function execute(Item $item): array
    {
        $scope = ['account_id' => $item->account_id, 'item_id' => $item->id];
        $rates = DB::table('item_allocations')->where($scope)->orderBy('center_id')->get()->groupBy('kind');
        $format = fn (string $kind) => $rates->get($kind, collect())->map(fn ($row) => [
            'center_id' => (int) $row->center_id,
            'percent' => (string) ($row->basis_points / 100),
        ])->values()->all();

        $linked = DB::table('item_financial_references')->where('account_id', $item->account_id)
            ->whereIn('id', array_filter([
                $item->getAttribute('revenue_plan_id'), $item->getAttribute('expense_plan_id'),
                ...$rates->flatten(1)->pluck('center_id')->all(),
            ]))->get(['id', 'name', 'kind', 'code', 'nature', 'result_classification', 'active', 'analytical']);

        return [
            'linked_references' => $linked->all(),
            ...$item->only([
                'id', 'description', 'unit', 'code', 'sale_price', 'reference_cost', 'active', 'revenue', 'expense',
                'revenue_plan_id', 'expense_plan_id',
            ]),
            'revenue_allocation' => $format('revenue'),
            'expense_allocation' => $format('expense'),
        ];
    }
}
