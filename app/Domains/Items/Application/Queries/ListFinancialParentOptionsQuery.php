<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ListFinancialParentOptionsQuery
{
    /** @return list<stdClass> */
    public function execute(AccessNode $node, FinancialReferenceKind $kind, ?ItemFinancialReference $record = null): array
    {
        $parents = DB::table('item_financial_references')->where('account_id', $node->accountId)
            ->where('kind', $kind->value)->where('analytical', false)
            ->where(function (Builder $query) use ($record, $kind): void {
                $query->where(function (Builder $eligible) use ($kind): void {
                    $eligible->where('active', true);
                    if ($kind === FinancialReferenceKind::Plan) {
                        $eligible->whereNotNull('nature');
                    }
                });
                if ($record?->parent_id !== null) {
                    $query->orWhere('id', $record->parent_id);
                }
            });

        if ($record !== null) {
            $parents->where('id', '!=', $record->id)->where('code', 'not like', $record->code.'.%');
        }

        return array_values($parents->orderBy('code')->get(['id', 'code', 'name', 'nature', 'result_classification', 'protected_root'])->all());
    }
}
