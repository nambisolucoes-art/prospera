<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Queries\ListFinancialSearchAncestorsQuery;
use App\Domains\Items\Application\Queries\ListFinancialTreeQuery;
use App\Domains\Items\Application\Reports\FinancialRegistryRow;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use Illuminate\Support\Facades\Gate;

/** Árvore completa, ou os resultados da busca com seus superiores, na ordem dos códigos. */
final readonly class ExportFinancialRegistryAction
{
    public function __construct(
        private ListFinancialTreeQuery $list,
        private ListFinancialSearchAncestorsQuery $ancestors,
    ) {}

    /** @return list<FinancialRegistryRow> */
    public function execute(AccessNode $node, FinancialReferenceKind $kind, string $search): array
    {
        Gate::authorize('account.financial-registry.list', $node);

        $records = $this->list->execute($node, $kind, $search);
        if ($search !== '') {
            $records = [...$records, ...$this->ancestors->execute($node, $kind, $records)];
        }

        $rows = [];
        foreach ($records as $record) {
            $rows[$record->code] = FinancialRegistryRow::fromRecord($record);
        }
        uksort($rows, static fn (int|string $a, int|string $b): int => strnatcmp((string) $a, (string) $b));

        return array_values($rows);
    }
}
