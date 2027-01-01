<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListFinancialTreeQuery
{
    /** @return array<int,stdClass> */
    public function execute(AccessNode $node, FinancialReferenceKind $kind, string $search): array
    {
        $query = DB::table('item_financial_references')
            ->where('account_id', $node->accountId)
            ->where('kind', $kind->value);

        if ($search !== '') {
            $needle = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn (Builder $matches) => $matches
                ->whereRaw("lower(name) like lower(?) escape '!'", [$needle])
                ->orWhereRaw("code like ? escape '!'", [$needle]));
        }

        return $query
            ->get(['id', 'name', 'code', 'level', 'analytical', 'active', 'nature', 'result_classification'])
            ->all();
    }
}
