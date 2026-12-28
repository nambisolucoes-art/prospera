<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Itens\Domain\Models\CatalogItem;

final readonly class FindCatalogItemQuery
{
    public function execute(int $accountId, int $id, bool $lock = false): CatalogItem
    {
        return CatalogItem::query()->where('account_id', $accountId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }
}
