<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Models\ItemFinancialReference;

final readonly class FinancialRegistryExistsQuery
{
    public function execute(AccessNode $node, FinancialReferenceKind $kind): bool
    {
        return ItemFinancialReference::where('account_id', $node->accountId)->where('kind', $kind->value)->exists();
    }
}
