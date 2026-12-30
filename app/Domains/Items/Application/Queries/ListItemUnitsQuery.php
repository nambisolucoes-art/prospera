<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListItemUnitsQuery
{
    /** @return LengthAwarePaginator<int,stdClass> */
    public function execute(int $accountId, int $perPage): LengthAwarePaginator
    {
        return DB::table('item_units')->where('account_id', $accountId)->orderBy('name')->orderBy('id')
            ->paginate($perPage, ['id', 'name', 'abbreviation'])->withQueryString();
    }
}
