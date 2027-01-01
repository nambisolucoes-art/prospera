<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\EntryReportLayout;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use Generator;

/**
 * Relatório de contas a receber ou a pagar em três desenhos: retrato agrupa por contraparte, paisagem lista uma parcela
 * por linha e sintético dá um bloco a cada parcela, com acréscimo e desconto.
 */
final readonly class EntryReportPdf
{
    private const LEFT = 20;

    private const LINE = 9.2;

    /** Colunas: posição, largura e alinhamento à direita. */
    private const PORTRAIT = [
        'description' => [20, 158, false], 'document' => [240, 58, true], 'issued' => [291, 48, true], 'due' => [341, 48, true],
        'settled' => [391, 48, true], 'account' => [480, 84, true], 'value' => [575, 90, true],
    ];

    private const LANDSCAPE = [
        'counterparty' => [20, 224, false], 'description' => [250, 200, false], 'document' => [510, 56, true],
        'issued' => [560, 48, true], 'due' => [611, 48, true], 'settled' => [662, 48, true], 'account' => [750, 84, true],
        'value' => [822, 68, true],
    ];

    /**
     * @param  list<string>  $identification
     * @param  list<string>  $filters
     * @param  iterable<EntryReportRow>  $rows
     * @param  list<array<string,mixed>>  $bills
     */
    public function render(
        EntryDirection $direction,
        EntryReportLayout $layout,
        array $identification,
        array $filters,
        iterable $rows,
        array $bills,
        string $userName,
    ): string {
        $title = 'Relatório de contas a '.($direction === EntryDirection::Receivable ? 'receber' : 'pagar')
            .($layout === EntryReportLayout::Summary ? ' - Sintético' : '');
        $pdf = new PdfDocument($title, $layout !== EntryReportLayout::Portrait);
        $pdf->addPage();
        $baseline = ReportHeader::draw($pdf, $identification);
        $this->text($pdf, self::LEFT, $baseline + 6, $title, 12, true);
        $baseline += 22;
        foreach (PdfDocument::wrap(PdfDocument::encode(implode('', $filters)), $pdf->width - 40, 10) as $line) {
            $pdf->text(self::LEFT, $baseline, $line, 10);
            $baseline += 11.64;
        }

        $body = match ($layout) {
            EntryReportLayout::Portrait => $this->portrait($pdf, $direction, $baseline + 10, $rows),
            EntryReportLayout::Landscape => $this->landscape($pdf, $direction, $baseline + 10, $rows),
            default => $this->summary($pdf, $direction, $baseline + 10, $rows),
        };
        $totals = ['count' => 0, 'charges' => Money::zero(), 'discount' => Money::zero(), 'open' => Money::zero(), 'paid' => Money::zero()];
        foreach ($body as $row) {
            $totals['count']++;
            $totals['charges'] = $totals['charges']->plus($row->charges);
            $totals['discount'] = $totals['discount']->plus($row->discount);
            $totals['open'] = $totals['open']->plus($row->balance);
            $totals['paid'] = $totals['paid']->plus($row->paid);
        }
        $top = $body->getReturn();
        if ($totals['count'] === 0) {
            $this->text($pdf, self::LEFT, $top + 10, 'Nenhuma parcela encontrada.', 8);
            $top += 16;
        }
        $top = $this->totals($pdf, $direction, $layout, $top + 6, $totals);
        if ($bills !== []) {
            $this->bills($pdf, $top + 24, $bills);
        }

        return $pdf->output(ReportHeader::footer($userName));
    }

    /** @param array<string,mixed> $bill */
    public static function billStatus(array $bill): string
    {
        return match ($bill['status']) {
            'cycle' => 'Ciclo aberto',
            'to-close' => 'A fechar',
            'paid' => 'Paga',
            'partial' => $bill['overdue'] ? 'Parcial vencida' : 'Parcial',
            default => $bill['overdue'] ? 'Vencida' : 'Fechada',
        };
    }

    /**
     * @param  iterable<EntryReportRow>  $rows
     * @return Generator<int,EntryReportRow,mixed,float>
     */
    private function portrait(PdfDocument $pdf, EntryDirection $direction, float $top, iterable $rows): Generator
    {
        $layout = EntryReportLayout::Portrait;
        $headings = ['Descrição', 'N° Doc.', 'Emis.', 'Venc.', ...$this->words($direction), 'Valor'];
        $top = $this->headings($pdf, $layout, $headings, $top);
        $group = null;
        $open = $paid = Money::zero();
        $striped = false;
        foreach ($rows as $row) {
            [$cells, $height] = $this->cells($layout, $row);
            if ($group?->personId !== $row->personId) {
                if ($group !== null) {
                    $top = $this->subtotal($pdf, $direction, $top, $open, $paid) + 14;
                }
                // O nome nunca fica sozinho no fim da página.
                if ($top + 20 + $height + 20 > $this->bottom($pdf)) {
                    $pdf->addPage();
                    $top = $this->headings($pdf, $layout, $headings, 20);
                }
                $group = $row;
                $open = $paid = Money::zero();
                $striped = false;
                $top = $this->group($pdf, $top, $row, false);
            } elseif ($top + $height + 20 > $this->bottom($pdf)) {
                $pdf->addPage();
                $top = $this->group($pdf, $this->headings($pdf, $layout, $headings, 20), $row, true);
                $striped = false;
            }
            $top = $this->row($pdf, $layout, $top, $cells, $height, $striped = ! $striped);
            $open = $open->plus($row->balance);
            $paid = $paid->plus($row->paid);
            yield $row;
        }

        return $group === null ? $top : $this->subtotal($pdf, $direction, $top, $open, $paid) + 8;
    }

    /**
     * @param  iterable<EntryReportRow>  $rows
     * @return Generator<int,EntryReportRow,mixed,float>
     */
    private function landscape(PdfDocument $pdf, EntryDirection $direction, float $top, iterable $rows): Generator
    {
        $layout = EntryReportLayout::Landscape;
        $headings = [$this->counterparty($direction), 'Descrição Parcela', 'N° Doc.', 'Emis.', 'Venc.', ...$this->words($direction), 'Valor'];
        $top = $this->headings($pdf, $layout, $headings, $top);
        $striped = true;
        foreach ($rows as $row) {
            [$cells, $height] = $this->cells($layout, $row);
            if ($top + $height > $this->bottom($pdf)) {
                $pdf->addPage();
                $top = $this->headings($pdf, $layout, $headings, 20);
            }
            $top = $this->row($pdf, $layout, $top, $cells, $height, $striped = ! $striped);
            yield $row;
        }

        return $top;
    }

    /**
     * @param  iterable<EntryReportRow>  $rows
     * @return Generator<int,EntryReportRow,mixed,float>
     */
    private function summary(PdfDocument $pdf, EntryDirection $direction, float $top, iterable $rows): Generator
    {
        $striped = true;
        foreach ($rows as $row) {
            $texts = [
                $this->wrap($row->document, 82), $this->wrap($row->description.($row->canceled ? '*' : ''), 205),
                $this->wrap(trim($row->counterparty.' '.$row->counterpartyDocument), 305),
            ];
            $accounts = $this->wrap($row->accounts, 330);
            $first = (max(array_map(count(...), $texts)) - 1) * self::LINE;
            $second = (count($accounts) - 1) * self::LINE;
            $height = 38 + $first + $second;
            if ($top + $height > $this->bottom($pdf)) {
                $pdf->addPage();
                $top = 20;
            }
            if ($striped = ! $striped) {
                $pdf->band(self::LEFT, $top, $pdf->width - 40, $height);
            }
            $pdf->line(self::LEFT, $top, $pdf->width - 20, $top);
            $line = $top + 9.5;
            foreach ([[20, 'N° Documento:', 88], [180, 'Descrição:', 230], [449, $this->counterparty($direction).':', 512]] as $index => [$x, $label, $at]) {
                $this->text($pdf, $x, $line, $label, 8, true);
                $this->lines($pdf, $at, $line, $texts[$index]);
            }
            $line += 12.5 + $first;
            $settlement = $direction === EntryDirection::Receivable ? 'Recebimento:' : 'Pagamento:';
            foreach ([[20, 'Emissão:', 65, $this->date($row->issuedOn)], [145, 'Vencimento:', 205, $this->date($row->dueOn)],
                [285, $settlement, 350, $this->date($row->settledOn)], [430, 'Bco/Conta:', 485, null]] as [$x, $label, $at, $value]) {
                $this->text($pdf, $x, $line, $label, 8, true);
                $value === null ? $this->lines($pdf, $at, $line, $accounts) : $this->text($pdf, $at, $line, $value, 8);
            }
            $line += 12 + $second;
            foreach ([[20, 'Valor:', 53, $row->amount], [170, 'Acréscimo:', 225, $row->charges], [340, 'Desconto:', 388, $row->discount],
                [504, 'Valor Total:', 560, $row->total()]] as [$x, $label, $at, $value]) {
                $this->text($pdf, $x, $line, $label, 8, true);
                $this->text($pdf, $at, $line, $this->money($value), 8);
            }
            $top += $height;
            yield $row;
        }

        return $top;
    }

    /** @return array<string,array{int,int,bool}> */
    private function columns(EntryReportLayout $layout): array
    {
        return $layout === EntryReportLayout::Portrait ? self::PORTRAIT : self::LANDSCAPE;
    }

    /** @return array{array<string,list<string>>,float} */
    private function cells(EntryReportLayout $layout, EntryReportRow $row): array
    {
        $texts = [
            'counterparty' => trim($row->counterparty.' '.$row->counterpartyDocument),
            'description' => $row->description.($row->canceled ? '*' : ''), 'document' => $row->document,
            'issued' => $this->date($row->issuedOn), 'due' => $this->date($row->dueOn), 'settled' => $this->date($row->settledOn),
            'account' => $row->accounts, 'value' => $this->money($row->total()),
        ];
        $cells = [];
        $lines = 1;
        foreach ($this->columns($layout) as $key => [, $width]) {
            $cells[$key] = $this->wrap($texts[$key], $width);
            $lines = max($lines, count($cells[$key]));
        }

        return [$cells, 14.2 + ($lines - 1) * self::LINE];
    }

    /** @param array<string,list<string>> $cells */
    private function row(PdfDocument $pdf, EntryReportLayout $layout, float $top, array $cells, float $height, bool $striped): float
    {
        if ($striped) {
            $pdf->band(self::LEFT, $top, $pdf->width - 40, $height);
        }
        foreach ($this->columns($layout) as $key => [$x, , $right]) {
            $this->lines($pdf, $x, $top + 9.8, $cells[$key], $right);
        }

        return $top + $height;
    }

    /** @param list<string> $headings */
    private function headings(PdfDocument $pdf, EntryReportLayout $layout, array $headings, float $top): float
    {
        foreach (array_values($this->columns($layout)) as $index => [$x, , $right]) {
            $this->text($pdf, $x, $top + 10, $headings[$index], 10, true, $right);
        }
        $pdf->line(self::LEFT, $top + 14.5, $pdf->width - 20, $top + 14.5);

        return $top + 15.5;
    }

    private function group(PdfDocument $pdf, float $top, EntryReportRow $row, bool $continued): float
    {
        $text = PdfDocument::encode(trim($row->counterparty.'   '.$row->counterpartyDocument).($continued ? ' (continuação)' : ''));
        $lines = PdfDocument::wrap($text, 440, 10, true);
        foreach ($lines as $index => $line) {
            $pdf->text(34, $top + 11.5 + $index * 11.5, $line, 10, true);
        }
        $this->text($pdf, $pdf->width - 20, $top + 11.5, $row->phone, 10, true, true);

        return $top + 17 + (count($lines) - 1) * 11.5;
    }

    private function subtotal(PdfDocument $pdf, EntryDirection $direction, float $top, Money $open, Money $paid): float
    {
        $receivable = $direction === EntryDirection::Receivable;
        $pdf->line(150, $top + 0.5, $pdf->width - 20, $top + 0.5);
        $this->text($pdf, 327, $top + 11.5, $receivable ? 'A receber:' : 'A pagar:', 10, true, true);
        $this->text($pdf, 427, $top + 11.5, $this->money($open), 10, true, true);
        $this->text($pdf, 442, $top + 11.5, $receivable ? 'Recebido:' : 'Pago:', 10, true);
        $this->text($pdf, $pdf->width - 20, $top + 11.5, $this->money($paid), 10, true, true);

        return $top + 16;
    }

    /** @param array{count:int,charges:Money,discount:Money,open:Money,paid:Money} $totals */
    private function totals(PdfDocument $pdf, EntryDirection $direction, EntryReportLayout $layout, float $top, array $totals): float
    {
        $receivable = $direction === EntryDirection::Receivable;
        $columns = [
            ['Total Registros', (string) $totals['count']], ['Total Acréscimo', $this->money($totals['charges'])],
            ['Total Desconto', $this->money($totals['discount'])],
            [$receivable ? 'Total a Receber' : 'Total a Pagar', $this->money($totals['open'])],
            [$receivable ? 'Total Recebido' : 'Total Pago', $this->money($totals['paid'])],
            ['Total Geral', $this->money($totals['open']->plus($totals['paid']))],
        ];
        $positions = match ($layout) {
            EntryReportLayout::Portrait => [3 => 350, 4 => 457, 5 => 560],
            EntryReportLayout::Landscape => [0 => 398, 3 => 594, 4 => 697, 5 => 800],
            default => [275, 382, 488, 594, 697, 800],
        };
        if ($top + 54 > $this->bottom($pdf)) {
            $pdf->addPage();
            $top = 20;
        }
        $pdf->box(self::LEFT, $top, $pdf->width - 40, 52);
        foreach ($positions as $index => $x) {
            $this->text($pdf, $x, $top + 16, $columns[$index][0], 10, true, true);
            $this->text($pdf, $x, $top + 38, $columns[$index][1], 10, false, true);
        }
        $this->lines($pdf, 25, $top + 36, $this->wrap('* Valor referente a parcela cancelada', 130));

        return $top + 52;
    }

    /** @param list<array<string,mixed>> $bills */
    private function bills(PdfDocument $pdf, float $top, array $bills): void
    {
        $scale = ($pdf->width - 40) / 555;
        $columns = [['Cartão', 0, false], ['Referência', 205, false], ['Venc.', 312, true], ['Situação', 322, false], ['Valor', 455, true], ['Pago', 505, true], ['A pagar', 555, true]];
        $heading = function (float $top) use ($pdf, $columns, $scale): float {
            $this->text($pdf, self::LEFT, $top + 10, 'Faturas de cartão, à parte do total', 10, true);
            foreach ($columns as [$label, $x, $right]) {
                $this->text($pdf, self::LEFT + $x * $scale, $top + 26, $label, 8, true, $right);
            }
            $pdf->line(self::LEFT, $top + 30, $pdf->width - 20, $top + 30);

            return $top + 31;
        };
        if ($top + 48 > $this->bottom($pdf)) {
            $pdf->addPage();
            $top = 20;
        }
        $top = $heading($top);
        foreach ($bills as $index => $bill) {
            $names = $this->wrap(implode(' ', array_filter([$bill['card'], $bill['description']])), 200 * $scale);
            $height = 14.2 + (count($names) - 1) * self::LINE;
            if ($top + $height > $this->bottom($pdf)) {
                $pdf->addPage();
                $top = $heading(20);
            }
            if ($index % 2 === 0) {
                $pdf->band(self::LEFT, $top, $pdf->width - 40, $height);
            }
            $total = Money::of($bill['total']);
            $paid = Money::of($bill['paid']);
            $this->lines($pdf, self::LEFT, $top + 9.8, $names);
            foreach ([(string) $bill['reference'], $this->date($bill['due_on']), self::billStatus($bill), $this->money($total),
                $this->money($paid), $this->money($total->minus($paid))] as $cell => $value) {
                [, $x, $right] = $columns[$cell + 1];
                $this->text($pdf, self::LEFT + $x * $scale, $top + 9.8, $value, 8, false, $right);
            }
            $top += $height;
        }
    }

    /** @return array{string,string} */
    private function words(EntryDirection $direction): array
    {
        return [$direction === EntryDirection::Receivable ? 'Receb.' : 'Pagto.', 'Bco/Conta'];
    }

    private function counterparty(EntryDirection $direction): string
    {
        return $direction === EntryDirection::Receivable ? 'Cliente' : 'Fornecedor';
    }

    private function bottom(PdfDocument $pdf): float
    {
        return $pdf->height - 34;
    }

    /** Sem o símbolo: a coluna inteira é em reais. */
    private function money(Money $value): string
    {
        return (string) preg_replace('/R\$\s*/u', '', $value->formatted());
    }

    private function date(?string $value): string
    {
        return $value === null ? '' : substr($value, 8, 2).'/'.substr($value, 5, 2).'/'.substr($value, 0, 4);
    }

    /** @return non-empty-list<string> */
    private function wrap(string $text, float $width): array
    {
        return PdfDocument::wrap(PdfDocument::encode($text), $width, 8);
    }

    /** @param list<string> $lines Linhas em Windows-1252. */
    private function lines(PdfDocument $pdf, float $x, float $baseline, array $lines, bool $right = false): void
    {
        foreach ($lines as $index => $line) {
            $pdf->text($x, $baseline + $index * self::LINE, $line, 8, false, $right);
        }
    }

    private function text(PdfDocument $pdf, float $x, float $baseline, string $text, float $size, bool $bold = false, bool $right = false): void
    {
        $pdf->text($x, $baseline, PdfDocument::encode($text), $size, $bold, $right);
    }
}
