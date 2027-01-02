<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;

/** Contas financeiras em folha deitada, por grupo. Cada grupo tem o próprio total: eles não se somam. */
final readonly class FinancialAccountsPdf
{
    private const LEFT = 22;

    private const LINE = 9.2;

    /** Título, posição e largura. */
    private const COLUMNS = [
        'name' => ['Conta', 24, 150], 'type' => ['Tipo', 180, 88], 'bank' => ['Banco, agência e conta', 274, 150],
        'plan' => ['Plano de contas', 430, 128],
    ];

    /** Título e borda direita. */
    private const AMOUNTS = ['credits' => ['Entradas', 626], 'debits' => ['Saídas', 688], 'closing' => ['', 752], 'balance' => ['Saldo atual', 820]];

    /** @param list<array<string,mixed>> $groups */
    public function render(
        ReportIdentity $identity,
        array $groups,
        StatementFilterData $period,
        bool $inactive,
        ?string $type,
        bool $balance,
        string $userName,
    ): string {
        $pdf = new PdfDocument('Contas Financeiras', true);
        $canvas = new DocumentCanvas($pdf, 0, $pdf->height - 34, static function () use ($pdf): float {
            $pdf->addPage();

            return 20;
        });
        $pdf->addPage();
        $canvas->top = ReportHeader::draw($pdf, $identity) + 6;
        $canvas->text(DocumentCanvas::LEFT, 'Contas Financeiras', 12, true);
        $canvas->top += 16;
        $canvas->paragraph('['.implode('][', [
            'Período entre '.$period->from->format('d/m/Y').' até '.$period->to->format('d/m/Y'),
            'Tipo: '.($type ?? 'todos'), 'Inativas: '.($inactive ? 'Sim' : 'Não'),
        ]).']', 10);
        $canvas->top += 14;
        $this->headings($canvas, $period, $balance);
        foreach ($groups as $group) {
            $this->group($canvas, $group, $period, $balance);
        }
        if ($groups === []) {
            $canvas->top += 10;
            $canvas->text(self::LEFT, 'Nenhuma conta encontrada.', 8);
        }

        return $pdf->output(ReportHeader::footer($userName));
    }

    private function headings(DocumentCanvas $canvas, StatementFilterData $period, bool $balance): void
    {
        $canvas->top += 10;
        foreach (self::COLUMNS as [$label, $x]) {
            $canvas->text($x, $label, 8, true);
        }
        foreach ($balance ? self::AMOUNTS : [] as $key => [$label, $right]) {
            $canvas->text($right, $key === 'closing' ? 'Em '.$period->to->format('d/m/Y') : $label, 8, true, true);
        }
        $canvas->top += 5.5;
    }

    /** @param array<string,mixed> $group */
    private function group(DocumentCanvas $canvas, array $group, StatementFilterData $period, bool $balance): void
    {
        foreach ($group['rows'] as $index => $row) {
            $cells = [];
            foreach (self::COLUMNS as $key => [, , $width]) {
                $text = $row[$key].($key === 'name' && ! $row['active'] ? ' (inativa)' : '');
                $cells[$key] = PdfDocument::wrap(PdfDocument::encode($text), $width, 8);
            }
            $height = 13 + (max(1, ...array_values(array_map(count(...), $cells))) - 1) * self::LINE;
            // O nome do grupo nunca fica sozinho no fim da página.
            $broke = $canvas->ensure($height + ($index === 0 ? 20 : 0));
            if ($broke) {
                $this->headings($canvas, $period, $balance);
            }
            if ($broke || $index === 0) {
                $this->title($canvas, $group, $index > 0);
            }
            $top = $canvas->top;
            if ($index % 2 === 1) {
                $canvas->pdf->band(self::LEFT, $top, 799, $height - 1);
            }
            $canvas->top += 9;
            foreach (self::COLUMNS as $key => [, $x]) {
                foreach ($cells[$key] ?? [] as $line => $text) {
                    $canvas->pdf->text($x, $canvas->top + $line * self::LINE, $text, 8);
                }
            }
            foreach ($balance ? self::AMOUNTS : [] as $key => [, $right]) {
                $canvas->text($right, $this->money($row[$key]), 8, false, true);
            }
            $canvas->top = $top + $height;
        }
        $canvas->top += 8;
    }

    /** @param array<string,mixed> $group */
    private function title(DocumentCanvas $canvas, array $group, bool $continued): void
    {
        $canvas->pdf->box(self::LEFT, $canvas->top, 799, 14);
        $canvas->top += 10;
        $canvas->text(24, $group['label'].($continued ? ' (continuação)' : ''), 8, true);
        if ($group['total'] !== null) {
            $canvas->text(820, $this->money($group['total']), 8, true, true);
        }
        $canvas->top += 4.5;
    }

    /** Sem o símbolo: a coluna inteira é em reais. */
    private function money(Money $value): string
    {
        return (string) preg_replace('/R\$\s*/u', '', $value->formatted());
    }
}
