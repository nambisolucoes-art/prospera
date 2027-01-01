<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Banks;

use App\Domains\Finance\Application\Data\ListCatalogData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListBanksQuery
{
    /** @return LengthAwarePaginator<int,stdClass> */
    public function execute(int $accountId, ListCatalogData $filters): LengthAwarePaginator
    {
        return DB::table('banks')
            ->where(fn ($query) => $query->whereNull('account_id')->orWhere('account_id', $accountId))
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($text) => $text
                ->whereLike('name', $filters->needle())->orWhereLike('short_name', $filters->needle())
                ->orWhere('code', $filters->search)))
            ->when($filters->status !== '', fn ($query) => $query->where('active', $filters->status === 'active'))
            ->orderByRaw('CASE WHEN account_id IS NULL THEN 1 ELSE 0 END')->orderByRaw('CASE WHEN code IS NULL THEN 1 ELSE 0 END')
            ->orderBy('code')->orderBy('name')->orderBy('id')
            ->paginate($filters->perPage, ['id', 'account_id', 'code', 'ispb', 'name', 'short_name', 'active'])->withQueryString();
    }
}
