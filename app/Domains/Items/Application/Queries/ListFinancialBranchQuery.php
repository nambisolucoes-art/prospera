<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListFinancialBranchQuery
{
    /** @return LengthAwarePaginator<int,stdClass> */
    public function execute(
        AccessNode $node,
        FinancialReferenceKind $kind,
        ?int $parentId,
        int $page,
        string $search = '',
    ): LengthAwarePaginator {
        $query = DB::table('item_financial_references as reference')
            ->leftJoin('item_financial_references as parent', function ($join): void {
                $join->on('parent.id', '=', 'reference.parent_id')
                    ->on('parent.account_id', '=', 'reference.account_id')->on('parent.kind', '=', 'reference.kind');
            })
            ->where('reference.account_id', $node->accountId)
            ->where('reference.kind', $kind->value);

        if ($search === '') {
            $query->where('reference.parent_id', $parentId);
        } else {
            $needle = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn (Builder $matches) => $matches
                ->whereRaw("lower(reference.name) like lower(?) escape '!'", [$needle])
                ->orWhereRaw("reference.code like ? escape '!'", [$needle]));
        }

        return $query->orderByRaw('length(reference.code)')->orderBy('reference.code')
            ->paginate(25, [
                'reference.id', 'reference.name', 'reference.analytical', 'reference.code', 'reference.level',
                'reference.nature', 'reference.result_classification', 'reference.transitory', 'reference.pass_through',
                'reference.active', 'reference.protected_root', 'reference.parent_id', 'parent.name as parent_name', 'parent.code as parent_code',
                'parent.nature as parent_nature', 'parent.result_classification as parent_result_classification',
            ], 'page', $page);
    }
}
