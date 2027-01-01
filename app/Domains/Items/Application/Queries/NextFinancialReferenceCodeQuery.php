<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Models\ItemFinancialReference;

final readonly class NextFinancialReferenceCodeQuery
{
    public function execute(int $accountId, FinancialReferenceKind $kind, ?ItemFinancialReference $parent): string
    {
        $prefix = $parent === null ? '' : $parent->code.'.';
        $last = ItemFinancialReference::where('account_id', $accountId)
            ->where('kind', $kind->value)->where('parent_id', $parent?->id)
            ->selectRaw('max(cast(substr(code, ?) as bigint)) as segment', [strlen($prefix) + 1])
            ->value('segment');

        return $prefix.((int) $last + 1);
    }
}
