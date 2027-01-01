<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Domain\Models\ItemFinancialReference;
use Illuminate\Support\Facades\DB;

final readonly class CountSubtreeClassificationsQuery
{
    /** @return array<string, int> */
    public function execute(ItemFinancialReference $record): array
    {
        return DB::table('item_financial_references')
            ->where('account_id', $record->account_id)->where('kind', $record->kind)
            ->where('code', 'like', $record->code.'.%')->whereNotNull('nature')
            ->selectRaw("coalesce(result_classification, '') as classification, count(*) as total")
            ->groupByRaw("coalesce(result_classification, '')")
            ->pluck('total', 'classification')->map(fn (mixed $total): int => (int) $total)->all();
    }
}
