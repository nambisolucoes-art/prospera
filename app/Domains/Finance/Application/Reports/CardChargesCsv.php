<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Domain\Enums\CorporateChargeStatus;
use App\Support\CsvFile;
use Carbon\CarbonImmutable;

/** Uma linha por parcela ou crédito do cartão. O crédito sai negativo, porque abate a fatura. */
final readonly class CardChargesCsv
{
    /** @param list<array<string,mixed>> $rows */
    public function render(array $rows): string
    {
        $file = new CsvFile([
            'Cartão', 'Fornecedor', 'Recibo', 'Data da compra', 'Parcela', 'Fechamento da fatura', 'Vencimento', 'Emissão da fatura',
            'Título da fatura', 'Situação', 'Valor',
        ]);
        $date = static fn (?string $value): string => $value === null ? '' : CarbonImmutable::parse($value)->format('d/m/Y');
        foreach ($rows as $row) {
            $file->write([
                CsvFile::text($row['card']), CsvFile::text($row['supplier']), CsvFile::text($row['receipt']), $date($row['purchased_on']),
                $row['credit'] ? 'Crédito' : $row['sequence'].' de '.$row['installments'], $date($row['closed_on'] ?? $row['closing_on']),
                $date($row['due_on']), $date($row['billed_on']), CsvFile::text($row['bill_title']),
                CorporateChargeStatus::from($row['status'])->label(), str_replace('.', ',', $row['amount']),
            ]);
        }

        return (string) stream_get_contents($file->stream());
    }
}
