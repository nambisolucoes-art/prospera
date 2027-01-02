<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\FinancialStatementLayout;
use App\Support\Money;
use App\Support\Pdf\Helvetica;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;
use Carbon\CarbonImmutable;

/**
 * Extrato em folha em pé, com a data em cada linha e um só valor, ou em folha deitada, agrupado por dia e com entradas
 * e saídas em colunas próprias. Os dois abrem com o saldo anterior e fecham com os quadros de resumo e de saldo.
 */
final readonly class FinancialStatementPdf
{
    private const LEFT = 20;

    private const LINE = 9.3;

    /** Posição e largura das colunas de texto, e borda direita do valor em pé. */
    private const DOCUMENT = [90, 92];

    private const HISTORY = [187, 209];

    private const WIDE_DOCUMENT = [20, 124];

    private const WIDE_HISTORY = [150, 350];

    private const AMOUNT = 479;

    /** Recuo do que compõe uma linha, e espaço do valor ao fim da mesma coluna. */
    private const INDENT = 12;

    private const PART_AMOUNT = 44;

    /**
     * @param  array<string,string|int>  $summary
     * @param  list<array<string,mixed>>  $rows
     * @param  array<int,list<array{name:string,note:string,amount:string}>>  $parts  Composição, pelo movimento
     * @param  list<array{label:string,amount:string}>  $composition
     */
    public function render(
        FinancialStatementLayout $layout,
        ReportIdentity $identity,
        string $accountName,
        StatementFilterData $filters,
        array $summary,
        array $rows,
        array $parts,
        array $composition,
        string $userName,
        FinancialAccountNature $nature,
    ): string {
        $wide = $layout === FinancialStatementLayout::Landscape;
        $pdf = new PdfDocument('Extrato de '.$accountName, $wide);
        $canvas = new DocumentCanvas($pdf, 0, $pdf->height - 36, static function () use ($pdf): float {
            $pdf->addPage();

            return 31.6;
        });
        $pdf->addPage();
        $canvas->top = ReportHeader::draw($pdf, $identity) + 8;
        $canvas->text(self::LEFT, 'Relatório de Extrato de Contas', 10, true);
        $canvas->top += $wide ? 19.5 : 17;
        $options = [
            'Banco/Conta: '.$accountName, 'Data de: '.$filters->from->format('d/m/Y'),
            'Data até: '.$filters->to->format('d/m/Y'), 'Exibir estornos: '.($filters->showReversals ? 'Sim' : 'Não'),
            ...($filters->onlyTransfers ? ['Só movimentações entre contas: Sim'] : []),
        ];
        $canvas->paragraph('['.implode('][', $options).']', 10);
        if ($summary['hidden'] > 0) {
            $canvas->paragraph('Os filtros ocultam '.($summary['hidden'] === 1 ? '1 movimento'
                : number_format((int) $summary['hidden'], 0, ',', '.').' movimentos').'. Total dos visíveis: '
                .Money::of($summary['visible_total'])->formatted().'. O saldo mostrado é o real da conta.', 8);
        }
        if ($summary['reversed'] > 0) {
            $canvas->paragraph(number_format((int) $summary['reversed'], 0, ',', '.')
                .' movimentos de baixas estornadas não aparecem e não entram nos totais. Eles se anulam e não mudam o saldo.', 8);
        }
        $canvas->top += $wide ? 3.6 : 1.6;
        $this->headings($canvas, $nature, $wide);

        $before = $filters->from->subDay();
        $opening = ['date' => $before->toDateString(), 'document' => '-', 'history' => $nature->statementWords()[2].' anterior',
            'amount' => $summary['opening'], 'balance' => $summary['opening'], 'parts' => []];
        $day = null;
        $striped = true;
        foreach ([$opening, ...$rows] as $index => $row) {
            $line = $index === 0 ? $opening : [
                ...$row, 'history' => $this->describe($row), 'parts' => $parts[$row['id']] ?? [],
            ];
            [$document, $history] = $wide ? [self::WIDE_DOCUMENT, self::WIDE_HISTORY] : [self::DOCUMENT, self::HISTORY];
            $cells = [[$document[0], $this->wrap((string) $line['document'], $document[1])], [$history[0], $this->wrap($line['history'], $history[1])]];
            $height = $this->height(max(count($cells[0][1]), count($cells[1][1])));
            $changed = $line['date'] !== $day;
            // A data do dia e a linha com composição nunca ficam sozinhas no fim da página.
            $broke = $canvas->ensure($height + ($wide && $changed ? 28 : 0) + ($line['parts'] === [] ? 0 : 22));
            if ($broke) {
                $this->headings($canvas, $nature, $wide);
            }
            if ($wide && ($changed || $broke)) {
                $canvas->top += $broke || $index === 0 ? 0 : 5;
                $this->day($canvas, $line['date'], ! $changed);
            }
            $striped = ! $striped;
            $day = $line['date'];
            $this->row($canvas, $line, $cells, $height, $striped, $nature, $wide);
            $this->parts($canvas, $line, $striped, $nature, $wide);
        }
        if ($rows === []) {
            $canvas->top += 12;
            $canvas->text(self::LEFT, (int) $summary['hidden'] + (int) $summary['reversed'] > 0 ? 'Os movimentos deste período estão ocultos.' : 'Nenhum movimento no período.', 8);
            $canvas->top += 6;
        }
        $this->totals($canvas, $accountName, $filters, $summary, $composition, $nature, $wide);

        return $pdf->output(ReportHeader::footer($userName));
    }

    private function headings(DocumentCanvas $canvas, FinancialAccountNature $nature, bool $wide): void
    {
        [$credits, $debits, $balance] = $nature->statementWords();
        if (! $wide) {
            $canvas->text(self::LEFT, 'Data', 9, true);
            $canvas->text(self::AMOUNT, 'Valor', 9, true, true);
        } else {
            [$credit, $debit] = $this->sides($nature);
            $canvas->text($credit, $credits, 9, true, true);
            $canvas->text($debit, $debits, 9, true, true);
        }
        $canvas->text($wide ? self::WIDE_DOCUMENT[0] : self::DOCUMENT[0], 'Nº Doc.', 9, true);
        $canvas->text($wide ? self::WIDE_HISTORY[0] : self::HISTORY[0], 'Histórico', 9, true);
        $canvas->text($this->last($canvas), $balance, 9, true, true);
        $canvas->pdf->line(self::LEFT, $canvas->top + 4.3, $this->last($canvas), $canvas->top + 4.3);
        $canvas->top += 8.8;
    }

    private function day(DocumentCanvas $canvas, string $date, bool $continued): void
    {
        $canvas->top += 17;
        $canvas->text(self::LEFT, 'Data', 10, true);
        $canvas->text(90, CarbonImmutable::parse($date)->format('d/m/Y').($continued ? ' (continuação)' : ''), 10, true);
        $canvas->top += 4.9;
    }

    /**
     * @param  array<string,mixed>  $line
     * @param  list<array{int,non-empty-list<string>}>  $cells
     */
    private function row(DocumentCanvas $canvas, array $line, array $cells, float $height, bool $striped, FinancialAccountNature $nature, bool $wide): void
    {
        $top = $canvas->top;
        // Com composição, a listra segue até o último item, sem falha entre as linhas.
        $this->stripe($canvas, $striped, $line['parts'] === [] ? $height - 1 : $height);
        foreach ($cells as [$x, $lines]) {
            foreach ($lines as $index => $text) {
                $canvas->pdf->text($x, $top + (count($lines) === 1 ? 8.6 : 7.4) + $index * self::LINE, $text, 8);
            }
        }
        $canvas->top = $top + 8.6;
        $amount = Money::of($line['amount']);
        $value = $this->money($amount->isNegative() ? $amount->negated() : $amount);
        if ($wide) {
            [$credit, $debit] = $this->sides($nature);
            $canvas->text($credit, $amount->isNegative() ? '-' : $value, 8, false, true);
            $canvas->text($debit, $amount->isNegative() ? $value : '-', 8, false, true);
        } else {
            $canvas->text(self::LEFT, CarbonImmutable::parse($line['date'])->format('d/m/Y'), 8);
            $canvas->text(self::AMOUNT, $value, 8, false, true);
            $canvas->text(485.6, $amount->isNegative() ? 'D' : 'C', 8);
        }
        $canvas->text($this->last($canvas), $this->position($line['balance'], $nature), 8, false, true);
        $canvas->top = $top + $height;
    }

    /**
     * O que compõe a linha fica recuado e dentro do histórico, para não ser somado como outra movimentação.
     *
     * @param  array<string,mixed>  $line
     */
    private function parts(DocumentCanvas $canvas, array $line, bool $striped, FinancialAccountNature $nature, bool $wide): void
    {
        [$x, $width] = $wide ? self::WIDE_HISTORY : self::HISTORY;
        $last = count($line['parts']) - 1;
        foreach ($line['parts'] as $index => $part) {
            $space = $width - self::INDENT - self::PART_AMOUNT;
            $lines = PdfDocument::wrap(PdfDocument::encode($part['name'].($part['note'] === '' ? '' : (str_ends_with($part['name'], '.') ? ' ' : '. ').$part['note'])), $space, 7);
            if (count($lines) > 1) {
                // Nome numa linha e observação na outra, sem separar um rótulo do valor dele.
                $lines = [...PdfDocument::wrap(PdfDocument::encode($part['name']), $space, 7), ...PdfDocument::wrap(PdfDocument::encode($part['note']), $space, 7)];
            }
            $height = 2 + count($lines) * 8.4 + ($index === $last ? 3 : 0);
            if ($canvas->ensure($height)) {
                $this->headings($canvas, $nature, $wide);
                if ($wide) {
                    $this->day($canvas, $line['date'], true);
                }
                $this->stripe($canvas, $striped, 12);
                $canvas->pdf->text($x, $canvas->top + 8.6, PdfDocument::encode($line['type'].' '.$line['number'].' (continuação)'), 8);
                $canvas->top += 12;
            }
            $this->stripe($canvas, $striped, $index === $last ? $height - 1 : $height);
            foreach ($lines as $position => $text) {
                $canvas->pdf->text($x + self::INDENT, $canvas->top + 7.4 + $position * 8.4, $text, 7);
            }
            $canvas->pdf->text($x + $width, $canvas->top + 7.4, PdfDocument::encode($this->money(Money::of($part['amount']))), 7, false, true);
            $canvas->top += $height;
        }
    }

    /**
     * @param  array<string,string|int>  $summary
     * @param  list<array{label:string,amount:string}>  $composition
     */
    private function totals(
        DocumentCanvas $canvas,
        string $accountName,
        StatementFilterData $filters,
        array $summary,
        array $composition,
        FinancialAccountNature $nature,
        bool $wide,
    ): void {
        [$credits, $debits, $balance] = $nature->statementWords();
        // Cartões e cheques têm palavras próprias no lugar de créditos e débitos.
        $named = $nature->statementWords()[0] !== 'Créditos';
        // Largura do quadro, borda direita do rótulo e borda direita do valor.
        [$width, $label, $value] = $wide ? [380, 200, 360] : [264, 168, 258];
        $movement = array_map(fn (array $row): array => [
            $this->wrap($row['label'].':', $label - 6, true), $this->money(Money::of($row['amount'])),
        ], $composition);
        $position = array_map(fn (array $row): array => [$this->wrap($row[0].':', $label - 6, true), $row[1]], [
            [$balance.' anterior em '.$filters->from->subDay()->format('d/m/Y'), $this->position($summary['opening'], $nature)],
            [$named ? $credits : 'Total de créditos', $this->money(Money::of($summary['credits']))],
            [$named ? $debits : 'Total de débitos', $this->money(Money::of($summary['debits'])->negated())],
            [$balance.' final em '.$filters->to->format('d/m/Y'), $this->position($summary['closing'], $nature)],
        ]);
        $measure = static fn (array $lines, float $step): float => 30
            + array_sum(array_map(static fn (array $line): float => $step + (count($line[0]) - 1) * self::LINE, $lines));
        if ($canvas->ensure(28 + max($measure($movement, 14), $measure($position, 19)))) {
            // Sozinhos na página, os quadros precisam dizer de quem são.
            $canvas->top += 6;
            $canvas->paragraph('Extrato de '.$accountName.', de '.$filters->from->format('d/m/Y').' até '.$filters->to->format('d/m/Y'), 9, true);
        }
        if ($summary['hidden'] > 0) {
            $canvas->top += 12;
            $canvas->paragraph('Os quadros incluem '.($summary['hidden'] === 1 ? 'o movimento oculto pelos filtros.'
                : 'os '.number_format((int) $summary['hidden'], 0, ',', '.').' movimentos ocultos pelos filtros.'), 8);
            $canvas->top -= 8;
        }
        $top = $canvas->top + 12;
        $boxes = [[$canvas->right() - $width, $balance, $position, 19], ...($movement === [] ? []
            : [[self::LEFT, 'Resumo da Movimentação no Período', $movement, 14]])];
        foreach ($boxes as [$x, $title, $lines, $step]) {
            $canvas->pdf->box($x, $top, $width, $measure($lines, $step));
            $title = PdfDocument::encode($title);
            $canvas->pdf->text($x + ($width - Helvetica::width($title, 11, true)) / 2, $top + 14.5, $title, 11, true);
            $baseline = $top + 20 + $step * .75;
            foreach ($lines as [$labels, $amount]) {
                foreach ($labels as $index => $text) {
                    $canvas->pdf->text($x + $label, $baseline + $index * self::LINE, $text, 8, true, true);
                }
                $canvas->pdf->text($x + $value, $baseline, PdfDocument::encode($amount), 8, false, true);
                $baseline += $step + (count($labels) - 1) * self::LINE;
            }
        }
    }

    private function stripe(DocumentCanvas $canvas, bool $striped, float $height): void
    {
        if ($striped) {
            $canvas->pdf->band(self::LEFT, $canvas->top, $this->last($canvas) - self::LEFT, $height);
        }
    }

    /** Altura de uma movimentação, pela quantidade de linhas de texto. */
    private function height(int $lines): float
    {
        return $lines === 1 ? 14 : 11.7 + ($lines - 1) * self::LINE;
    }

    private function last(DocumentCanvas $canvas): float
    {
        return $canvas->right() - 1;
    }

    /** @return array{float,float} Borda direita de entradas e de saídas. Título comprido afasta a segunda coluna. */
    private function sides(FinancialAccountNature $nature): array
    {
        $debits = Helvetica::width(PdfDocument::encode($nature->statementWords()[1]), 9, true);

        return [611, max(701, 611 + 12 + $debits)];
    }

    /** @param array<string,mixed> $row */
    private function describe(array $row): string
    {
        $counterparty = (string) $row['counterparty'];
        $description = (string) $row['description'];

        return $row['type'].' '.$row['number'].($description === '' ? '' : ': '.$description)
            .($counterparty === '' || str_contains($description, $counterparty) ? '' : ' ('.$counterparty.')')
            .implode('', array_map(static fn (string $text): string => ' - '.$text, array_filter([$row['tax_document'], $row['method']], filled(...))))
            .(filled($row['reason']) ? '. Motivo: '.$row['reason'] : '')
            .($row['reversed_by'] === null ? '' : '. Estornada pela operação '.$row['reversed_by'])
            .($row['registered_on'] === null ? ''
                : '. Registrado em '.CarbonImmutable::parse($row['registered_on'])->format('d/m/Y'));
    }

    /** O que a empresa deve ao cartão aparece positivo, como "A pagar". */
    private function position(mixed $value, FinancialAccountNature $nature): string
    {
        $balance = Money::of($value);

        return $this->money(in_array($nature, [FinancialAccountNature::CardPayable, FinancialAccountNature::CheckPayable], true) ? $balance->negated() : $balance);
    }

    /** Sem o símbolo: a coluna inteira é em reais. */
    private function money(Money $value): string
    {
        return (string) preg_replace('/R\$\s*/u', '', $value->formatted());
    }

    /** @return non-empty-list<string> */
    private function wrap(string $text, float $width, bool $bold = false): array
    {
        return PdfDocument::wrap(PdfDocument::encode($text), $width, 8, $bold);
    }
}
