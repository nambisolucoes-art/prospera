<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;
use Carbon\CarbonImmutable;

/** Cartão em retrato: por fornecedor, o que já foi faturado e o que não foi, com o total de cada parte. */
final readonly class CardChargesPdf
{
    private const ROW = 12;

    private const SECTIONS = ['rest' => 'Restante de Fatura Antiga', 'billed' => 'Faturado', 'open' => 'Não Faturado', 'other' => 'Estornado ou Reembolsado'];

    /** Aparecem como na listagem, sem somar com as demais: o restante já está no faturado, e o estornado não se deve. */
    private const APART = ['rest', 'other'];

    private const STATUSES = ['' => 'Todos', 'open' => 'Em aberto', 'billed' => 'Faturados',
        'credit' => 'Créditos', 'cancelled' => 'Estornados'];

    /** @param list<array<string,mixed>> $rows */
    public function render(ReportIdentity $identity, string $card, array $rows, ListCardChargesData $filters, string $userName): string
    {
        $pdf = new PdfDocument('Cartões');
        $canvas = new DocumentCanvas($pdf, 0, $pdf->height - 36, static function () use ($pdf): float {
            $pdf->addPage();

            return 24;
        });
        $pdf->addPage();
        $canvas->top = ReportHeader::draw($pdf, $identity) + 6;
        $canvas->text(DocumentCanvas::LEFT, 'Cartões', 12, true);
        $canvas->top += 18;
        $canvas->paragraph('['.implode('][', $this->filters($card, $filters)).']', 10);
        $canvas->top += 12;
        $this->headings($canvas);
        $pdf->box(DocumentCanvas::LEFT, $canvas->top, $canvas->right() - DocumentCanvas::LEFT, 13);
        $canvas->top += 9.5;
        $canvas->text(DocumentCanvas::LEFT + 3, $card, 8, true);
        $canvas->top += 14;

        $suppliers = [];
        foreach ($rows as $row) {
            $section = match (true) {
                $row['remainder'] => 'rest', $row['open'] => 'open', $row['bill_id'] !== null => 'billed', default => 'other',
            };
            $suppliers[(string) $row['supplier']][$section][] = $row;
        }
        uksort($suppliers, static fn (int|string $first, int|string $second): int => strcasecmp((string) $first, (string) $second));
        $totals = [];
        foreach ($suppliers as $name => $sections) {
            $first = true;
            foreach (self::SECTIONS as $key => $label) {
                if (! isset($sections[$key])) {
                    continue;
                }
                $total = $this->section($canvas, $first ? (string) $name : null, (string) $name, $label, $sections[$key]);
                $first = false;
                $totals[$key] = ($totals[$key] ?? Money::zero())->plus($total);
            }
        }
        if ($totals === []) {
            $canvas->text(DocumentCanvas::LEFT + 3, 'Nenhum registro encontrado.', 8);
        } else {
            $this->ensure($canvas, 60);
            $canvas->top += 6;
            foreach (self::SECTIONS as $key => $label) {
                if (isset($totals[$key])) {
                    $this->total($canvas, 'Total '.$label.':', $totals[$key]);
                }
            }
            $due = array_diff_key($totals, array_flip(self::APART));
            $this->total($canvas, 'Total Geral:', Money::sum(array_values($due === [] ? $totals : $due)));
        }

        return $pdf->output(ReportHeader::footer($userName));
    }

    /** @return list<string> */
    private function filters(string $card, ListCardChargesData $filters): array
    {
        $types = ['due' => 'Vencimento', 'closing' => 'Fechamento', 'purchase' => 'Compra'];
        $day = static fn (?CarbonImmutable $value, string $empty): string => $value?->format('d/m/Y') ?? $empty;

        return array_values(array_filter([
            'A Pagar', 'Cartão de Crédito: '.$card, 'Situação: '.self::STATUSES[$filters->status],
            $filters->reference === null ? null : 'Fatura: '.CorporateChargeQuery::month($filters->reference),
            $filters->due === '' ? null : 'Prazo: '.($filters->due === 'overdue' ? 'vencidas' : 'a vencer'),
            $filters->from === null && $filters->to === null ? null
                : $types[$filters->dateType].' de '.$day($filters->from, 'sempre').' até '.$day($filters->to, 'sempre'),
            $filters->search === '' ? null : 'Busca: '.$filters->search,
        ]));
    }

    /** @param non-empty-list<array<string,mixed>> $rows */
    private function section(DocumentCanvas $canvas, ?string $heading, string $name, string $label, array $rows): Money
    {
        $this->ensure($canvas, self::ROW * ($heading === null ? 3 : 4));
        if ($heading !== null) {
            $canvas->text(DocumentCanvas::LEFT + 3, $heading, 8, true);
            $canvas->top += self::ROW;
        }
        $canvas->text(DocumentCanvas::LEFT + 4, $label, 8, true);
        $canvas->top += self::ROW + 1;
        $date = static fn (?string $value): string => $value === null ? '' : CarbonImmutable::parse($value)->format('d/m/Y');
        foreach ($rows as $row) {
            if ($this->ensure($canvas, self::ROW)) {
                $canvas->text(DocumentCanvas::LEFT + 3, $name.', '.$label.' (continuação)', 8, true);
                $canvas->top += self::ROW + 1;
            }
            foreach ([34 => $date($row['purchased_on']), 120 => $date($row['closed_on'] ?? $row['closing_on']), 200 => $date($row['due_on']),
                280 => $date($row['billed_on']), 372 => $row['credit'] ? 'Crédito' : $row['sequence'].'/'.$row['installments']] as $x => $text) {
                $canvas->text($x, $text, 8);
            }
            $canvas->text(488, mb_substr((string) $row['receipt'], 0, 16), 8, false, true);
            $canvas->text($canvas->right() - 1, $this->money(Money::of($row['amount'])), 8, false, true);
            $canvas->top += self::ROW;
        }
        $total = Money::sum(array_map(static fn (array $row): Money => Money::of($row['amount']), $rows));
        $this->ensure($canvas, self::ROW * 2);
        $this->total($canvas, 'Total '.$label.':', $total);

        return $total;
    }

    private function total(DocumentCanvas $canvas, string $label, Money $value): void
    {
        $canvas->pdf->line(320, $canvas->top - 5, $canvas->right(), $canvas->top - 5);
        $canvas->top += 4;
        $canvas->text(488, $label, 8, true, true);
        $canvas->text($canvas->right() - 1, $this->money($value), 8, true, true);
        $canvas->top += 14;
    }

    private function ensure(DocumentCanvas $canvas, float $height): bool
    {
        if (! $canvas->ensure($height)) {
            return false;
        }
        $this->headings($canvas);
        $canvas->top += 9;

        return true;
    }

    private function headings(DocumentCanvas $canvas): void
    {
        foreach ([30 => 'Compra', 116 => 'Fechamento', 196 => 'Vencimento', 276 => 'Faturado em', 372 => 'Parcela'] as $x => $label) {
            $canvas->text($x, $label, 9, true);
        }
        $canvas->text(488, 'Número', 9, true, true);
        $canvas->text($canvas->right() - 1, 'Valor', 9, true, true);
        $canvas->top += 5;
    }

    /** Sem o símbolo: a coluna inteira é em reais. */
    private function money(Money $value): string
    {
        return (string) preg_replace('/R\$\s*/u', '', $value->formatted());
    }
}
