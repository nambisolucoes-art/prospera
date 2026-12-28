<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class SearchCatalogItemsQuery
{
    /** @return list<stdClass> */
    public function execute(AccessNode $node, string $search): array
    {
        return array_values(DB::table('catalog_items as c')
            ->where('c.account_id', $node->accountId)
            ->whereLike('c.description', '%'.addcslashes($search, '\\%_').'%')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('company_items as i')
                ->whereColumn('i.catalog_item_id', 'c.id')->whereColumn('i.account_id', 'c.account_id')
                ->where('i.company_id', $node->companyId))
            ->orderBy('c.description')
            ->orderBy('c.id')
            ->limit(20)
            ->get(['c.id', 'c.description', 'c.unit'])->all());
    }
}
