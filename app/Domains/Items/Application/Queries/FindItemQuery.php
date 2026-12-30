<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Domain\Models\Item;

final readonly class FindItemQuery
{
    public function execute(int $accountId, int $id, bool $lock = false): Item
    {
        return Item::query()->where('account_id', $accountId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }
}
