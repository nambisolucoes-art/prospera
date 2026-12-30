<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Plataforma\Domain\Models\Client;

final readonly class LockItemAccountQuery
{
    public function execute(int $accountId): void
    {
        Client::query()->lockForUpdate()->findOrFail($accountId);
    }
}
