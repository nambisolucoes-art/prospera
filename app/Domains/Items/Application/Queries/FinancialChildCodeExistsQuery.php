<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Domain\Models\ItemFinancialReference;

final readonly class FinancialChildCodeExistsQuery
{
    public function execute(ItemFinancialReference $parent, string $segment): bool
    {
        return ItemFinancialReference::where('account_id', $parent->account_id)
            ->where('kind', $parent->kind)->where('parent_id', $parent->id)
            ->where('code', $parent->code.'.'.$segment)->exists();
    }
}
