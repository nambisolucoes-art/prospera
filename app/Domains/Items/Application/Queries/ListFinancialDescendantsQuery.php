<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Domain\Models\ItemFinancialReference;
use Illuminate\Database\Eloquent\Collection;

final readonly class ListFinancialDescendantsQuery
{
    /** @return Collection<int, ItemFinancialReference> */
    public function execute(ItemFinancialReference $root): Collection
    {
        return ItemFinancialReference::where('account_id', $root->account_id)->where('kind', $root->kind)
            ->where('code', 'like', $root->code.'.%')->orderBy('level')->orderBy('id')->get();
    }
}
