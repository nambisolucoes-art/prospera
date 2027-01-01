<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Banks;

use App\Domains\Finance\Application\Data\ListCatalogData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Catálogo oficial, sem os bancos que as contas cadastraram. */
final readonly class ListBankCatalogQuery
{
    /** @return LengthAwarePaginator<int,stdClass> */
    public function execute(ListCatalogData $filters): LengthAwarePaginator
    {
        return DB::table('banks')->whereNull('account_id')
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($text) => $text
                ->whereLike('name', $filters->needle())->orWhereLike('short_name', $filters->needle())
                ->orWhere('code', $filters->search)->orWhere('ispb', $filters->search)))
            ->when($filters->status !== '', fn ($query) => $query->where('active', $filters->status === 'active'))
            ->orderBy('code')->orderBy('name')->orderBy('id')
            ->paginate($filters->perPage, ['id', 'code', 'ispb', 'name', 'short_name', 'active', 'last_seen_at'])->withQueryString();
    }

    public function synchronizedAt(): ?string
    {
        $date = DB::table('banks')->whereNull('account_id')->max('last_seen_at');

        return $date === null ? null : (string) $date;
    }
}
