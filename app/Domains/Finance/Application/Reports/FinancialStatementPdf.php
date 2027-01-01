<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use Carbon\CarbonImmutable;

/** Extrato em A4, com os mesmos filtros, totais e avisos da tela. */
final readonly class FinancialStatementPdf
{
    private const LEFT = 20;

    private const RIGHT = 575;

    private const BOTTOM = 800;

    /**
     * @param  array<string,string|int>  $summary
     * @param  list<array<string,mixed>>  $rows
     * @param  array<string,array<string,string>>  $days
     */
    public function render(
        FinanceContext $context,
        string $accountName,
        StatementFilterData $filters,
        array $summary,
        array $rows,
        array $days,
        string $userName,
        FinancialAccountNature $nature,
    ): string {
        [$credits, $debits, $balance] = $nature->statementWords();
        // O que a empresa deve ao cartão aparece positivo, como "A pagar".
        $signed = static fn (mixed $value): string => ($nature === FinancialAccountNature::CardPayable
            ? Money::of($value)->negated() : Money::of($value))->formatted();
        $pdf = new PdfDocument('Extrato');
        $pdf->addPage();
        $pdf->png(resource_path('reports/prospera.png'), self::LEFT, 20, 89, 60);
        $this->text($pdf, 120, 30, $context->companyName, 10, true);
        $this->text($pdf, 120, 42, (string) $context->companyDocument, 9);
        $this->text($pdf, self::LEFT, 96, 'Extrato de '.$accountName, 11, true);
        $options = '[ Período: '.$filters->from->format('d/m/Y').' a '.$filters->to->format('d/m/Y').' ]  [ Estornos: '
            .($filters->showReversals ? 'exibidos' : 'ocultos').' ]'
            .($filters->onlyTransfers ? '  [ Só movimentações entre contas ]' : '');
        $this->text($pdf, self::LEFT, 110, $options, 9);
        $x = self::LEFT;
        foreach (['opening' => $balance.' anterior', 'credits' => $credits, 'debits' => $debits, 'closing' => $balance.' final'] as $key => $label) {
            $this->text($pdf, $x, 130, $label, 8);
            $this->text($pdf, $x, 143, in_array($key, ['opening', 'closing'], true) ? $signed($summary[$key]) : Money::of($summary[$key])->formatted(), 10, true);
            $x += 139;
        }
        $top = 156.0;
        if ($summary['hidden'] > 0) {
            $this->text($pdf, self::LEFT, 162, 'Os filtros ocultam '.$summary['hidden'].' linha(s). Total das visíveis: '
                .Money::of($summary['visible_total'])->formatted().'. O saldo mostrado é o real da conta.', 8);
            $top = 170.0;
        }
        $top = $this->heading($pdf, $top, $balance);

        $day = null;
        $striped = false;
        foreach ($rows as $position => $row) {
            $lines = PdfDocument::wrap(PdfDocument::encode($this->describe($row)), 250, 8);
            $height = 13 + (count($lines) - 1) * 10;
            $continued = false;
            if ($top + $height + 30 > self::BOTTOM) {
                $pdf->addPage();
                $top = $this->heading($pdf, 20, $balance);
                $continued = $row['date'] === $day;
            }
            if ($row['date'] !== $day || $continued) {
                $day = $row['date'];
                $title = CarbonImmutable::parse($day)->format('d/m/Y').($continued ? ' (continuação)' : '');
                $this->text($pdf, self::LEFT, $top + 10, $title, 8, true);
                $top += 14;
                $striped = false;
            }
            if ($striped = ! $striped) {
                $pdf->band(self::LEFT, $top, self::RIGHT - self::LEFT, $height);
            }
            $this->text($pdf, 30, $top + 9, (string) ($row['document'] ?? ''), 8);
            foreach ($lines as $index => $line) {
                $pdf->text(125, $top + 9 + $index * 10, $line, 8);
            }
            $this->text($pdf, 480, $top + 9, Money::of($row['amount'])->formatted(), 8, false, true);
            $this->text($pdf, self::RIGHT - 3, $top + 9, $signed($row['balance']), 8, false, true);
            $top += $height;
            if (($rows[$position + 1]['date'] ?? null) !== $day) {
                $closing = $credits.' '.Money::of($days[$day]['credits'])->formatted().'   '.$debits.' '
                    .Money::of($days[$day]['debits'])->formatted().'   '.$balance.' do dia '
                    .$signed($days[$day]['closing']);
                $this->text($pdf, self::RIGHT - 3, $top + 10, $closing, 8, true, true);
                $top += 16;
            }
        }
        if ($rows === []) {
            $this->text($pdf, self::LEFT, $top + 10, 'Nenhum movimento no período.', 8);
        }

        $issued = CarbonImmutable::now('America/Sao_Paulo')->format('d/m/Y H:i');

        return $pdf->output(PdfDocument::encode('Emitido em '.$issued.' por '.$userName));
    }

    private function heading(PdfDocument $pdf, float $top, string $balance): float
    {
        $this->text($pdf, 30, $top + 12, 'Documento', 8, true);
        $this->text($pdf, 125, $top + 12, 'Descrição', 8, true);
        $this->text($pdf, 480, $top + 12, 'Valor', 8, true, true);
        $this->text($pdf, self::RIGHT - 3, $top + 12, $balance, 8, true, true);
        $pdf->line(self::LEFT, $top + 17, self::RIGHT, $top + 17);

        return $top + 20;
    }

    /** @param array<string,mixed> $row */
    private function describe(array $row): string
    {
        return $row['type'].' '.$row['number'].(filled($row['description']) ? ': '.$row['description'] : '')
            .(filled($row['reason']) ? '. Motivo: '.$row['reason'] : '')
            .($row['reversed_by'] === null ? '' : '. Estornada pela operação '.$row['reversed_by'])
            .($row['registered_on'] === null ? ''
                : '. Registrado em '.CarbonImmutable::parse($row['registered_on'])->format('d/m/Y'));
    }

    private function text(
        PdfDocument $pdf,
        float $x,
        float $baseline,
        string $text,
        float $size,
        bool $bold = false,
        bool $right = false,
    ): void {
        $pdf->text($x, $baseline, PdfDocument::encode($text), $size, $bold, $right);
    }
}
