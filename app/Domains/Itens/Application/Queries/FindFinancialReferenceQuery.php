<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Itens\Domain\Enums\FinancialReferenceKind;
use App\Domains\Itens\Domain\Models\ItemFinancialReference;

final readonly class FindFinancialReferenceQuery
{
    public function execute(AccessNode $node, FinancialReferenceKind $kind, int $id): ItemFinancialReference
    {
        return ItemFinancialReference::where('account_id', $node->accountId)
            ->where('company_id', $node->companyId)->where('kind', $kind->value)->findOrFail($id);
    }
}
