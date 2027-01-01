<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Support\CsvFile;
use Carbon\CarbonImmutable;

/** Uma linha por movimentação, com as colunas da tela. */
final readonly class MovementReportCsv
{
    /**
     * @param  list<array<string,mixed>>  $rows
     * @return resource
     */
    public function render(array $rows)
    {
        $file = new CsvFile([
            'Data', 'Tipo', 'Número', 'Origem', 'Destino', 'Documento', 'Descrição', 'Motivo', 'Valor', 'Situação',
            'Motivo do estorno', 'Registrada por',
        ]);
        foreach ($rows as $row) {
            $file->write([
                CarbonImmutable::parse($row['date'])->format('d/m/Y'), $row['type'], (string) $row['number'],
                CsvFile::text($row['source']), CsvFile::text($row['target']), CsvFile::text($row['document']),
                CsvFile::text($row['description']), CsvFile::text($row['reason']), str_replace('.', ',', $row['amount']),
                $row['reversed'] ? 'Estornada' : ($row['outdated'] ? 'Conferir' : 'Registrada'),
                CsvFile::text($row['reversal_reason']), CsvFile::text($row['user']),
            ]);
        }

        return $file->stream();
    }
}
