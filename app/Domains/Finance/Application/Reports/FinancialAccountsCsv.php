<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Support\CsvFile;
use App\Support\Money;

/** Uma linha por conta financeira, com os dados do cartão da tela. */
final readonly class FinancialAccountsCsv
{
    /** @param list<array<string,mixed>> $groups */
    public function render(array $groups, StatementFilterData $period, bool $balance): string
    {
        $file = new CsvFile([
            'Grupo', 'Conta', 'Tipo', 'Banco, agência e conta', 'Plano de contas', 'Situação',
            ...($balance ? ['Entradas', 'Saídas', 'Saldo em '.$period->to->format('d/m/Y'), 'Saldo atual'] : []),
        ]);
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                $file->write([
                    $group['label'], CsvFile::text($row['name']), CsvFile::text($row['type']), CsvFile::text($row['bank']),
                    CsvFile::text($row['plan']), $row['active'] ? 'Ativa' : 'Inativa',
                    ...($balance ? array_map(
                        static fn (Money $value): string => str_replace('.', ',', $value->decimal()),
                        [$row['credits'], $row['debits'], $row['closing'], $row['balance']],
                    ) : []),
                ]);
            }
        }

        return (string) stream_get_contents($file->stream());
    }
}
