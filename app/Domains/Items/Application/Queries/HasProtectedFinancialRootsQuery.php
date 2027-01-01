<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Models\ItemFinancialReference;

final readonly class HasProtectedFinancialRootsQuery
{
    public function execute(int $accountId, FinancialReferenceKind $kind): bool
    {
        return $kind === FinancialReferenceKind::Plan && ItemFinancialReference::where('account_id', $accountId)
            ->where('kind', $kind->value)->where('protected_root', true)->exists();
    }
}
