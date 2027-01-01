<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;
use Carbon\CarbonImmutable;

/**
 * Demonstrativo do título, com o que já foi quitado e o que falta. Não comprova pagamento.
 *
 * Folha em pé, com os totais e a assinatura no fim. Duas vias dividem a folha; sem espaço, cada via ganha as próprias páginas.
 */
final readonly class StatementPdf
{
    private const STATUS = [
        'open' => 'Em aberto', 'partial' => 'Parcial', 'settled' => 'Quitado', 'renegotiated' => 'Renegociado', 'canceled' => 'Cancelado',
    ];

    private const LINE = 12;

    /** Onde termina cada metade da folha em duas vias, na linha de corte. */
    private const HALF = 400;

    /** @param list<array<string,mixed>> $titles */
    public function render(EntryDirection $direction, ReportIdentity $identity, array $titles, bool $twoCopies): string
    {
        $pdf = new PdfDocument('Demonstrativo');
        foreach ($titles as $title) {
            if (! $twoCopies) {
                $this->paged($pdf, $direction, $identity, $title, null);

                continue;
            }
            $measure = new PdfDocument('');
            $measure->addPage();
            if ($this->body(new DocumentCanvas($measure, 0), $direction, $identity, $title, '1ª via') + $this->closingHeight($title) > self::HALF) {
                $this->paged($pdf, $direction, $identity, $title, '1ª via');
                $this->paged($pdf, $direction, $identity, $title, '2ª via');

                continue;
            }
            $pdf->startDocument();
            foreach (['1ª via', '2ª via'] as $index => $copy) {
                $canvas = new DocumentCanvas($pdf, $index * self::HALF);
                $this->body($canvas, $direction, $identity, $title, $copy);
                $this->closing($canvas, $direction, $title, ($index + 1) * self::HALF);
            }
        }

        return $pdf->output(PdfDocument::encode('Emitido em '.CarbonImmutable::now('America/Sao_Paulo')->format('d/m/Y H:i')));
    }

    /** @param array<string,mixed> $title */
    private function paged(PdfDocument $pdf, EntryDirection $direction, ReportIdentity $identity, array $title, ?string $copy): void
    {
        $pdf->startDocument();
        $bottom = 2 * self::HALF;
        $canvas = new DocumentCanvas($pdf, 0, $bottom, static function () use ($pdf, $title): float {
            $pdf->addPage();
            $pdf->text(DocumentCanvas::LEFT, 26, PdfDocument::encode('Demonstrativo nº '.$title['entry']['number'].', continuação'), 9, true, false);

            return 48;
        });
        $this->body($canvas, $direction, $identity, $title, $copy);
        $canvas->ensure($this->closingHeight($title));
        $this->closing($canvas, $direction, $title, $bottom);
    }

    /**
     * Cabeçalho, partes, itens e parcelas.
     *
     * @param  array<string,mixed>  $title
     * @return float Onde terminou.
     */
    private function body(DocumentCanvas $canvas, EntryDirection $direction, ReportIdentity $identity, array $title, ?string $copy): float
    {
        $entry = $title['entry'];
        $right = $canvas->right();
        $column = $right - 175;
        $canvas->top = ReportHeader::draw($canvas->pdf, $identity, $canvas->top);
        if ($copy !== null) {
            $canvas->text($right, $copy, 9, false, true);
        }
        $canvas->top += 14;
        $single = count($entry['installments']) === 1 ? $entry['installments'][0]['due_on'] : null;
        $canvas->text(DocumentCanvas::LEFT, 'DEMONSTRATIVO Nº:   '.$entry['number'], 8.5, true);
        $canvas->text(240, 'Emissão:   '.ReceiptPdf::date($entry['issued_on']), 8.5, true);
        $this->pair($canvas, $column, 'Vencimento:', $single === null ? count($entry['installments']).' parcelas' : ReceiptPdf::date($single));
        $canvas->top += 20;

        $start = $canvas->top;
        foreach ([(string) $entry['counterparty']['label'], ...$title['address']] as $line) {
            $canvas->paragraph($line, 8.5, true, width: $column - DocumentCanvas::LEFT - 10);
            $canvas->top += 2;
        }
        $end = $canvas->top;
        $canvas->top = $start;
        foreach (array_filter([
            'CPF/CNPJ:' => $title['document'], 'Fone:' => $title['phone'], 'Documento:' => $entry['document_number'],
            'Competência:' => CarbonImmutable::parse($entry['competence'].'-01')->format('m/Y'),
        ], filled(...)) as $label => $value) {
            $this->pair($canvas, $column, $label, (string) $value);
            $canvas->top += 13.5;
        }
        $canvas->top = max($end, $canvas->top);

        $canvas->table([['Discriminação', .53, false], ['Quantidade', .15, true], ['Valor Unitário', .16, true], ['Valor Total', .16, true]],
            array_map(static fn (array $item): array => [
                $item['description'].(filled($item['complement']) ? ', '.$item['complement'] : ''), str_replace('.', ',', $item['quantity']).' '.$item['unit'],
                self::plain(Money::of($item['unit_price'])), self::plain(Money::of($item['gross'])),
            ], $entry['items']));
        if ($single === null) {
            // Abatimento não é dinheiro recebido: ganha coluna própria quando existe.
            $reduced = Money::sum(array_map(static fn (array $row): Money => Money::of($row['reduced']), $entry['installments']))->isPositive();
            $canvas->table([['Parcela', .1, false], ['Vencimento', $reduced ? .15 : .22, false], ['Situação', $reduced ? .17 : .22, false], ['Valor', .145, true],
                ['Quitado', .145, true], ...($reduced ? [['Abatido', .13, true]] : []), ['Saldo', $reduced ? .16 : .17, true]],
                array_map(static fn (array $row): array => [
                    $row['sequence'].'/'.$entry['last_sequence'], ReceiptPdf::date($row['due_on']), $row['overdue'] ? 'Vencida' : self::STATUS[$row['status']],
                    self::plain(Money::of($row['amount'])), self::plain(Money::of($row['settled'])->minus(Money::of($row['reduced']))),
                    ...($reduced ? [self::plain(Money::of($row['reduced']))] : []),
                    self::plain($row['status'] === 'canceled' ? Money::zero() : Money::of($row['balance'])),
                ], $entry['installments']));
        }

        return $canvas->top;
    }

    /** @param array<string,mixed> $title */
    private function closingHeight(array $title): float
    {
        return count($this->totals($title)) * self::LINE + 42;
    }

    /**
     * Totais, data da quitação e assinatura, encostados no fim da folha ou da via.
     *
     * @param  array<string,mixed>  $title
     */
    private function closing(DocumentCanvas $canvas, EntryDirection $direction, array $title, float $bottom): void
    {
        $entry = $title['entry'];
        $right = $canvas->right();
        $canvas->top = $bottom - $this->closingHeight($title) + 10;
        foreach ($this->totals($title) as $label => $value) {
            $strong = in_array($label, ['VALOR TOTAL:', 'SALDO:'], true);
            $canvas->text($right - 170, $label, $strong ? 9 : 8, true);
            $canvas->text($right - 3, self::plain($value), $strong ? 9 : 8, $strong, true);
            $canvas->top += self::LINE;
        }

        $standing = $this->standing($entry);
        $methods = array_values(array_unique(array_merge(...array_map(static fn (array $row): array => array_column($row['payments'], 'method'), $standing))));
        $dates = array_values(array_unique(array_map(static fn (array $row): string => ReceiptPdf::date($row['effective_on']), $standing)));
        $notes = array_values(array_filter([
            in_array($entry['status'], ['open', 'settled'], true) ? null : 'Situação: '.self::STATUS[$entry['status']],
            $methods === [] ? null : ($entry['status'] === 'settled' ? 'Quitado com: ' : 'Recebido com: ').implode(', ', $methods),
            $entry['description'],
        ], filled(...)));
        if ($direction === EntryDirection::Payable) {
            $notes = str_replace('Recebido com: ', 'Pago com: ', $notes);
        }
        $canvas->top = $bottom - 24 - count($notes) * 13 - 6;
        foreach ($notes as $note) {
            $canvas->text(DocumentCanvas::LEFT + 4, $this->fit($note, $right - 190 - DocumentCanvas::LEFT), 8);
            $canvas->top += 13;
        }
        $canvas->top = $bottom - 24;
        $when = match (count($dates)) {
            0 => '___/___/___',
            1, 2, 3 => implode(', ', $dates),
            default => 'em '.count($dates).' datas, a última em '.end($dates),
        };
        $canvas->text(DocumentCanvas::LEFT + 4, ($direction === EntryDirection::Receivable ? 'Recebido' : 'Pago').'     '.$when, 8);
        $canvas->pdf->line($right - 200, $bottom - 20, $right, $bottom - 20);
        $canvas->top = $bottom - 11;
        $canvas->text(DocumentCanvas::LEFT + 4, 'A quitação deste título se dará mediante comprovante de pagamento.', 8);
        $canvas->paragraph('Assinatura', 8, false, true, $right - 200);
        for ($x = DocumentCanvas::LEFT; $x < $right; $x += 8) {
            $canvas->pdf->line($x, $bottom, min($x + 5, $right), $bottom);
        }
    }

    /**
     * Valor total = recebido + renegociado + cancelado + saldo, menos o que foi devolvido com a dívida mantida. As partes só
     * aparecem quando o título não está todo em aberto nem todo quitado.
     *
     * @param  array<string,mixed>  $title
     * @return array<string,Money>
     */
    private function totals(array $title): array
    {
        $entry = $title['entry'];
        $sum = static fn (string $key): Money => Money::sum(array_map(static fn (array $row): Money => Money::of($row[$key]), $entry['installments']));
        $freight = Money::sum(array_map(static fn (array $item): Money => Money::of($item['freight']), $entry['items']));
        $charges = Money::of($entry['charges']);
        // Frete só se separa quando faz parte do valor somado ao título.
        $freight = $freight->cents <= $charges->cents ? $freight : Money::zero();
        // Juros e multa são cobrados na baixa, além do valor do título.
        $added = Money::zero();
        foreach ($this->standing($entry) as $settlement) {
            foreach ($settlement['installments'] as $part) {
                $added = $added->plus(Money::of($part['interest']))->plus(Money::of($part['fine']));
            }
        }
        $reduced = $sum('reduced');
        // Devolução com a dívida mantida reabre a parcela, que já vem sem ela. O recebido volta a mostrar tudo o que entrou.
        $reopened = Money::zero();
        foreach ($entry['settlements'] as $settlement) {
            if ($settlement['purpose'] === 'refund' && $settlement['reversal'] === null && $settlement['refund_entry'] === null) {
                $reopened = $reopened->plus(Money::sum(array_map(static fn (array $part): Money => Money::of($part['principal']), $settlement['installments'])));
            }
        }
        $settled = $sum('settled')->minus($reduced)->plus($added)->plus($reopened);
        $balance = $entry['canceled'] === null ? $sum('balance') : Money::zero();
        $split = $settled->isPositive() && $balance->isPositive() || $entry['canceled'] !== null || ! $sum('renegotiated')->isZero() || ! $title['refunded']->isZero() || ! $title['refund_due']->isZero();

        $total = Money::of($entry['net'])->plus($added)->minus($reduced);

        return [
            (count($entry['items']) === 1 ? 'Valor do item:' : 'Valor dos itens:') => Money::of($entry['gross']),
            ...($freight->isZero() ? [] : ['Frete:' => $freight]),
            'Acréscimo:' => $charges->minus($freight)->plus($added),
            'Desconto: (-)' => Money::of($entry['discount'])->plus($reduced),
            'VALOR TOTAL:' => $total,
            ...($split ? [($entry['direction'] === 'receivable' ? 'Recebido:' : 'Pago:') => $settled] : []),
            ...($sum('renegotiated')->isZero() ? [] : ['Renegociado:' => $sum('renegotiated')]),
            ...($title['refunded']->isZero() ? [] : ['Devolvido:' => $title['refunded']]),
            ...($title['refund_due']->isZero() ? [] : ['A devolver:' => $title['refund_due']]),
            ...($entry['canceled'] === null ? [] : ['Cancelado:' => $total->minus($settled)]),
            ...($split ? ['SALDO:' => $balance] : []),
        ];
    }

    /**
     * Baixas em vigor, sem as estornadas nem as de devolução.
     *
     * @param  array<string,mixed>  $entry
     * @return list<array<string,mixed>>
     */
    private function standing(array $entry): array
    {
        return array_values(array_filter($entry['settlements'], static fn (array $row): bool => $row['purpose'] === 'settlement' && $row['reversal'] === null));
    }

    private function pair(DocumentCanvas $canvas, float $x, string $label, string $value): void
    {
        $canvas->text($x, $label, 8.5, true);
        $canvas->text($x + 62, $value, 8.5, true);
    }

    private function fit(string $text, float $width): string
    {
        $lines = PdfDocument::wrap(PdfDocument::encode($text), $width, 8);

        return mb_convert_encoding($lines[0], 'UTF-8', 'Windows-1252').(count($lines) > 1 ? '...' : '');
    }

    private static function plain(Money $value): string
    {
        return trim(str_replace('R$', '', $value->formatted()), " \u{A0}");
    }
}
