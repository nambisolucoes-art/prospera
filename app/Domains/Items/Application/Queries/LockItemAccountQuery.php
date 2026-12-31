<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Platform\Domain\Models\Client;

final readonly class LockItemAccountQuery
{
    public function execute(int $accountId): Client
    {
        return Client::query()->lockForUpdate()->findOrFail($accountId);
    }
}
