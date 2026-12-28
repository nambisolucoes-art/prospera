<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Itens\Domain\Enums\FinancialReferenceKind;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListFinancialBranchQuery
{
    /** @return LengthAwarePaginator<int,stdClass> */
    public function execute(AccessNode $node, FinancialReferenceKind $kind, ?int $parentId, int $page): LengthAwarePaginator
    {
        return DB::table('item_financial_references')
            ->where('account_id', $node->accountId)->where('company_id', $node->companyId)
            ->where('kind', $kind->value)->where('parent_id', $parentId)
            ->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name', 'analytical'], 'page', $page);
    }
}
