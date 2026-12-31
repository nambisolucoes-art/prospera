<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Application\Queries;

use App\Domains\Platform\Domain\Models\Client;

final readonly class FindAccountingAccountQuery
{
    public function execute(int $accountId, bool $lock = false): Client
    {
        return Client::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($accountId);
    }
}
