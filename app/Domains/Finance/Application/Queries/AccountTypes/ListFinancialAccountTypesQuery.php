<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\AccountTypes;

use App\Domains\Finance\Application\Data\ListCatalogData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListFinancialAccountTypesQuery
{
    /** @return LengthAwarePaginator<int,stdClass> */
    public function execute(int $accountId, ListCatalogData $filters): LengthAwarePaginator
    {
        return DB::table('financial_account_types')->where('account_id', $accountId)
            ->when($filters->search !== '', fn ($query) => $query->whereLike('name', $filters->needle()))
            ->when($filters->status !== '', fn ($query) => $query->where('active', $filters->status === 'active'))
            ->orderBy('name')->orderBy('id')
            ->paginate($filters->perPage, ['id', 'name', 'nature', 'requires_branch', 'requires_number', 'technical_key', 'active'])->withQueryString();
    }
}
