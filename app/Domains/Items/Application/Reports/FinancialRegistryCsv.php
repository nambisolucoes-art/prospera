<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Reports;

use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Support\CsvFile;

/** Plano de contas ou centros de custos em CSV. */
final readonly class FinancialRegistryCsv
{
    /** @param list<FinancialRegistryRow> $rows */
    public function render(FinancialReferenceKind $kind, array $rows): string
    {
        $plan = $kind === FinancialReferenceKind::Plan;
        $file = new CsvFile([
            'Código', 'Descrição', 'Nível', 'Tipo', ...($plan ? ['Natureza', 'Classificação'] : []), 'Situação',
        ]);

        foreach ($rows as $row) {
            $file->write([
                $row->code,
                CsvFile::text($row->name),
                (string) $row->level,
                $row->type(),
                ...($plan ? [$row->natureLabel(), $row->classification?->label() ?? ''] : []),
                $row->situation(),
            ]);
        }

        return (string) stream_get_contents($file->stream());
    }
}
