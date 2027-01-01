<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Organization\Domain\ValueObjects\ReceiptText;
use App\Support\AmountInWords;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;
use Carbon\CarbonImmutable;

/** Recibo do que foi recebido, ou comprovante do que a empresa pagou. Cada título começa em página própria. */
final readonly class ReceiptPdf
{
    /** O comprovante é da empresa que pagou, e não um recibo do fornecedor. */
    private const PAYMENT_TEXT = 'Registramos que na data de {data} pagamos a {contraparte} ({documento}) a importância de {valor_extenso} ({valor}) '
        .'referente aos títulos discriminados abaixo:';

    private const MONTHS = [
        1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
    ];

    /** @param list<array<string,mixed>> $titles Cada título com o resultado de EntryDocumentQuery::receipt() em `receipt`. */
    public function render(EntryDirection $direction, ReportIdentity $identity, string $text, array $titles, CarbonImmutable $today): string
    {
        $receiving = $direction === EntryDirection::Receivable;
        $name = $receiving ? 'Recibo' : 'Comprovante de pagamento';
        $pdf = new PdfDocument($name);
        foreach ($titles as $title) {
            $entry = $title['entry'];
            $receipt = $title['receipt'];
            $pdf->startDocument();
            $canvas = new DocumentCanvas($pdf, ReportHeader::draw($pdf, $identity) + 22, $pdf->height - 50, static function () use ($pdf, $name, $entry): float {
                $pdf->addPage();
                $pdf->text(DocumentCanvas::LEFT, 26, PdfDocument::encode($name.' nº '.$entry['number'].', continuação'), 9, true, false);

                return 48;
            });
            $canvas->paragraph(mb_strtoupper($name).' Nº '.$entry['number'], 12, true, true);
            $canvas->top += 8;
            $canvas->paragraph(ReceiptText::fill($receiving ? $text : self::PAYMENT_TEXT, [
                'data' => self::dates($receipt['dates']), 'contraparte' => (string) $entry['counterparty']['label'], 'documento' => (string) $title['document'],
                'valor' => $receipt['total']->formatted(), 'valor_extenso' => AmountInWords::reais($receipt['total']),
            ]), 10, false, true);
            $canvas->top += 18;
            $canvas->table([['Item', .52, false], ['Quantidade', .14, true], ['Unitário', .17, true], ['Total', .17, true]], array_map(static fn (array $item): array => [
                $item['description'], str_replace('.', ',', $item['quantity']).' '.$item['unit'], Money::of($item['unit_price'])->formatted(), Money::of($item['gross'])->formatted(),
            ], $entry['items']));
            $canvas->table([
                ['Parcela', .1, false], ['Vencimento', .15, false], ['Valor da parcela', .17, true], ['Principal', .16, true],
                ['Acréscimo', .13, true], ['Desconto', .13, true], [$receiving ? 'Recebido' : 'Pago', .16, true],
            ], array_map(static fn (array $row): array => [
                $row['name'], self::date($row['due_on']), $row['amount']->formatted(), $row['principal']->formatted(), $row['charges']->formatted(),
                $row['discount']->formatted(), $row['total']->formatted(),
            ], $receipt['installments']));
            $canvas->table([['Data', .15, false], ['Forma', .32, false], ['Conta', .36, false], ['Valor', .17, true]], array_map(static fn (array $row): array => [
                self::date($row['on']), $row['method'], $row['account'], $row['amount']->formatted(),
                // A assinatura acompanha pelo menos a última forma usada.
            ], $receipt['payments']), 135);
            if ($receipt['refunded']->isPositive()) {
                $canvas->top += 4;
                $canvas->paragraph('Este título teve devolução de '.$receipt['refunded']->formatted().'.');
            }
            if ($receipt['refund_due']->isPositive()) {
                $canvas->paragraph('Há devolução registrada de '.$receipt['refund_due']->formatted().', ainda não paga.');
            }
            $canvas->ensure(90);
            $canvas->top += 70;
            $canvas->text(DocumentCanvas::LEFT, ($identity->city === null ? '' : $identity->city.', ').self::written($today).'.');
            $pdf->line($canvas->right() - 270, $canvas->top - 10, $canvas->right(), $canvas->top - 10);
            $canvas->top += 2;
            $canvas->paragraph($identity->name.($identity->document === null ? '' : ' ('.$identity->document.')'), 9, false, true, $canvas->right() - 270);
        }

        return $pdf->output(PdfDocument::encode('Emitido em '.CarbonImmutable::now('America/Sao_Paulo')->format('d/m/Y H:i')));
    }

    /** @param list<string> $dates */
    private static function dates(array $dates): string
    {
        $written = array_map(static fn (string $date): string => self::written(CarbonImmutable::parse($date)), $dates);
        $last = array_pop($written);

        return $written === [] ? (string) $last : implode(', ', $written).' e '.$last;
    }

    private static function written(CarbonImmutable $date): string
    {
        return $date->day.' de '.self::MONTHS[$date->month].' de '.$date->year;
    }

    public static function date(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d/m/Y');
    }
}
