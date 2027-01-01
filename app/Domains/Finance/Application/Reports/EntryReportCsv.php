<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\CsvFile;
use App\Support\Money;
use Carbon\CarbonImmutable;

/** Uma linha por parcela, com valores e datas que a planilha reconhece. */
final readonly class EntryReportCsv
{
    /**
     * @param  iterable<EntryReportRow>  $rows
     * @param  list<array<string,mixed>>  $bills
     * @return resource
     */
    public function render(EntryDirection $direction, iterable $rows, array $bills)
    {
        $receivable = $direction === EntryDirection::Receivable;
        $date = static fn (?string $value): string => $value === null ? '' : CarbonImmutable::parse($value)->format('d/m/Y');
        $money = static fn (Money $value): string => str_replace('.', ',', $value->decimal());
        $file = new CsvFile([
            ...($receivable ? [] : ['Tipo']), $receivable ? 'Cliente' : 'Fornecedor', 'CPF/CNPJ', 'Telefone', 'Lançamento', 'Parcela',
            'Descrição', 'Documento', 'Emissão', 'Competência', 'Vencimento', $receivable ? 'Recebimento' : 'Pagamento', 'Banco/Conta',
            'Forma prevista', 'Valor', 'Acréscimos', 'Descontos', $receivable ? 'Recebido' : 'Pago', 'Renegociado', 'Saldo', 'Situação',
        ]);

        foreach ($rows as $row) {
            [$year, $month] = explode('-', $row->competence);
            $file->write([
                ...($receivable ? [] : ['Parcela']), CsvFile::text($row->counterparty), $row->counterpartyDocument, $row->phone,
                (string) $row->number, $row->installment, CsvFile::text($row->description), CsvFile::text($row->document),
                $date($row->issuedOn), $month.'/'.$year, $date($row->dueOn), $date($row->settledOn), CsvFile::text($row->accounts),
                CsvFile::text($row->method), $money($row->amount), $money($row->charges), $money($row->discount), $money($row->paid),
                $money($row->renegotiated), $money($row->balance), $row->situation(),
            ]);
        }
        foreach ($bills as $bill) {
            $file->write([
                'Fatura de cartão', CsvFile::text($bill['card']), '', '', '', '', CsvFile::text($bill['description']), '',
                $date($bill['closed_on']), (string) $bill['reference'], $date($bill['due_on']), '', '', '', $money(Money::of($bill['total'])), '0,00',
                '0,00', $money(Money::of($bill['paid'])), '0,00', $money(Money::of($bill['total'])->minus(Money::of($bill['paid']))),
                EntryReportPdf::billStatus($bill),
            ]);
        }

        return $file->stream();
    }
}
