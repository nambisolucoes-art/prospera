<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Itens\Domain\Models\CompanyItem;

final readonly class FindCompanyItemQuery
{
    public function execute(AccessNode $node, int $id, bool $lock = false): CompanyItem
    {
        return CompanyItem::query()->where('account_id', $node->accountId)->where('company_id', $node->companyId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }
}
