<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListFinancialSearchAncestorsQuery
{
    /**
     * @param  array<int,stdClass>  $matches
     * @return list<stdClass>
     */
    public function execute(AccessNode $node, FinancialReferenceKind $kind, array $matches): array
    {
        $prefixes = [];
        foreach ($matches as $match) {
            $segments = explode('.', $match->code);
            array_pop($segments);
            $prefix = '';
            foreach ($segments as $segment) {
                $prefix = $prefix === '' ? $segment : $prefix.'.'.$segment;
                $prefixes[$prefix] = $prefix;
            }
        }

        if ($prefixes === []) {
            return [];
        }

        return array_values(DB::table('item_financial_references')
            ->where('account_id', $node->accountId)->where('kind', $kind->value)->whereIn('code', $prefixes)
            ->get([
                'id', 'name', 'code', 'level', 'parent_id', 'analytical', 'active', 'protected_root',
                'nature', 'result_classification', 'transitory', 'pass_through',
            ])->all());
    }
}
