<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Items\Application\Queries\ListFinancialDescendantsQuery;
use App\Domains\Items\Domain\Models\ItemFinancialReference;

final readonly class UpdateFinancialSubtreeAction
{
    public function __construct(private ListFinancialDescendantsQuery $listDescendants) {}

    /** The caller holds the account lock and the audit transaction. */
    public function execute(ItemFinancialReference $before, ItemFinancialReference $after): void
    {
        $descendants = $this->listDescendants->execute($before);
        foreach ($descendants as $descendant) {
            $descendant->reviseFromAncestor($after, $before->code, $before->level);
        }
        foreach ($descendants as $descendant) {
            if ($descendant->isDirty()) {
                $descendant->saveOrFail();
            }
        }
    }
}
