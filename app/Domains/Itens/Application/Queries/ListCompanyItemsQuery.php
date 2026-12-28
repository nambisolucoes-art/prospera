<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Itens\Application\Data\ListItemsData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListCompanyItemsQuery
{
    /**
     * @param  list<int>  $companyIds
     * @return LengthAwarePaginator<int,stdClass>
     */
    public function execute(int $accountId, array $companyIds, ListItemsData $filters): LengthAwarePaginator
    {
        $column = str_starts_with($filters->sort, 'code-') ? 'i.code' : 'c.description';
        $direction = str_ends_with($filters->sort, '-desc') ? 'desc' : 'asc';
        $needle = '%'.addcslashes($filters->search, '\\%_').'%';

        return DB::table('company_items as i')
            ->join('catalog_items as c', fn ($join) => $join
                ->on('c.id', '=', 'i.catalog_item_id')->on('c.account_id', '=', 'i.account_id'))
            ->join('companies as owner', fn ($join) => $join
                ->on('owner.id', '=', 'i.company_id')->on('owner.account_id', '=', 'i.account_id'))
            ->join('item_units as u', fn ($join) => $join
                ->on('u.code', '=', 'c.unit')->on('u.account_id', '=', 'c.account_id'))
            ->where('i.account_id', $accountId)
            ->whereIn('i.company_id', $companyIds)
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('c.description', $needle)->orWhereLike('i.code', $needle)))
            ->when($filters->status !== '', fn ($query) => $query->where('i.active', $filters->status === 'active'))
            ->when($filters->usage !== '', fn ($query) => $query->where('i.'.$filters->usage, true))
            ->orderBy($column, $direction)
            ->orderBy('i.id')
            ->select([
                'i.id', 'i.company_id', 'owner.code as company_code', 'c.description', 'u.abbreviation as unit',
                'i.code', 'i.active', 'i.sale_price', 'i.reference_cost',
            ])
            ->selectRaw('coalesce(owner.trade_name, owner.name) as company_name')
            ->paginate($filters->perPage)
            ->withQueryString();
    }
}
