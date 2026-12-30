<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Application\Data\ListItemsData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListItemsQuery
{
    /** @return LengthAwarePaginator<int,stdClass> */
    public function execute(int $accountId, ListItemsData $filters): LengthAwarePaginator
    {
        $column = str_starts_with($filters->sort, 'code-') ? 'i.code' : 'i.description';
        $direction = str_ends_with($filters->sort, '-desc') ? 'desc' : 'asc';
        $needle = '%'.addcslashes($filters->search, '\\%_').'%';

        return DB::table('items as i')
            ->join('item_units as u', fn ($join) => $join
                ->on('u.code', '=', 'i.unit')->on('u.account_id', '=', 'i.account_id'))
            ->where('i.account_id', $accountId)
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('i.description', $needle)->orWhereLike('i.code', $needle)))
            ->when($filters->status !== '', fn ($query) => $query->where('i.active', $filters->status === 'active'))
            ->when($filters->usage !== '', fn ($query) => $query->where('i.'.$filters->usage, true))
            ->orderBy($column, $direction)
            ->orderBy('i.id')
            ->select([
                'i.id', 'i.description', 'u.abbreviation as unit',
                'i.code', 'i.active', 'i.sale_price', 'i.reference_cost',
            ])
            ->paginate($filters->perPage)
            ->withQueryString();
    }
}
