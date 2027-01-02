<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Support\CsvFile;
use Carbon\CarbonImmutable;

/** Uma linha por cheque. */
final readonly class ChecksCsv
{
    /** @param list<array<string,mixed>> $rows */
    public function render(array $rows): string
    {
        $file = new CsvFile([
            'Tipo', 'Contraparte', 'Lançamento', 'Titular', 'Número', 'Banco', 'Agência', 'Conta', 'Data de cadastro', 'Bom para',
            'Situação', 'Data da situação', 'Conta atual', 'Valor',
        ]);
        $date = static fn (string $value): string => CarbonImmutable::parse($value)->format('d/m/Y');
        foreach ($rows as $row) {
            $file->write([
                $row['kind_label'], CsvFile::text($row['counterparty']), (string) ($row['entry']['number'] ?? ''), CsvFile::text($row['holder']),
                CsvFile::text($row['number']), CsvFile::text($row['bank']), CsvFile::text($row['branch']), CsvFile::text($row['account_number']),
                $date($row['registered_on']), $date($row['good_on']), $row['status_label'], $date($row['status_on']),
                CsvFile::text($row['account_name']), str_replace('.', ',', $row['amount']),
            ]);
        }

        return (string) stream_get_contents($file->stream());
    }
}
