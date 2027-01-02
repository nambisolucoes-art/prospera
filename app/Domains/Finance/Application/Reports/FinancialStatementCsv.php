<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Support\CsvFile;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Uma linha por movimentação, com os mesmos filtros e saldos da tela, e logo abaixo uma por item que a compõe. O valor do
 * item tem coluna própria: somar entradas e saídas não conta nada duas vezes.
 */
final readonly class FinancialStatementCsv
{
    /**
     * @param  list<array<string,mixed>>  $rows
     * @param  array<string,array{credits:string,debits:string,closing:string,movements:int}>  $days
     * @param  array<int,list<array{name:string,note:string,amount:string}>>  $parts
     * @return resource
     */
    public function render(array $rows, array $days, array $parts, FinancialAccountNature $nature)
    {
        [$credits, $debits, $balance] = $nature->statementWords();
        $money = static fn (Money $value): string => str_replace('.', ',', $value->decimal());
        $file = new CsvFile([
            'Data', 'Operação', 'Número', 'Descrição', 'Contraparte', 'Documento', 'Plano de contas', $credits, $debits, $balance,
            'Motivo', 'Estornada pela operação', 'Ocultos no dia', 'Composição', 'Valor da composição',
        ]);
        $shown = array_count_values(array_column($rows, 'date'));
        foreach ($rows as $row) {
            $amount = Money::of($row['amount']);
            // O que a empresa deve no cartão ou em cheques aparece positivo, como na tela.
            $position = in_array($nature, [FinancialAccountNature::CardPayable, FinancialAccountNature::CheckPayable], true) ? Money::of($row['balance'])->negated() : Money::of($row['balance']);
            $file->write([
                CarbonImmutable::parse($row['date'])->format('d/m/Y'), $row['type'], (string) $row['number'],
                CsvFile::text($row['description']), CsvFile::text($row['counterparty']), CsvFile::text($row['document']),
                CsvFile::text($row['plan']), $amount->isPositive() ? $money($amount) : '', $amount->isPositive() ? '' : $money($amount),
                $money($position), CsvFile::text($row['reason']), (string) ($row['reversed_by'] ?? ''),
                // Os filtros escondem linhas que contam no saldo: sem isto, o salto pareceria erro.
                (string) ($days[$row['date']]['movements'] - $shown[$row['date']]), '', '',
            ]);
            foreach ($parts[$row['id']] ?? [] as $part) {
                $file->write([
                    CarbonImmutable::parse($row['date'])->format('d/m/Y'), $row['type'], (string) $row['number'], ...array_fill(0, 10, ''),
                    CsvFile::text($part['name'].($part['note'] === '' ? '' : ', '.$part['note'])), $money(Money::of($part['amount'])),
                ]);
            }
        }

        return $file->stream();
    }
}
