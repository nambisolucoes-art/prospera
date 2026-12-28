<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Organizacao\Domain\Models\Company;

final readonly class LockItemCompanyQuery
{
    public function execute(AccessNode $node): void
    {
        Company::query()->where('account_id', $node->accountId)->where('active', true)
            ->lockForUpdate()->findOrFail($node->companyId);
    }
}
