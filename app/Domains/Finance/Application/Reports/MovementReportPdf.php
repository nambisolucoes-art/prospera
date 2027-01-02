<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Application\Data\Movements\ListMovementsData;
use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Domain\Enums\MovementReportLayout;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;
use Carbon\CarbonImmutable;

/**
 * Movimentação de conta em três desenhos: padrão agrupa por conta, analítico detalha cada linha em folha deitada e
 * sintético resume em folha em pé. Abre com o saldo anterior e fecha com o saldo final de cada conta.
 */
final readonly class MovementReportPdf
{
    private const LEFT = 22;

    private const LINE = 9.2;

    /** Colunas de texto: título, posição e largura. */
    private const STANDARD = [
        'number' => ['N° Oper.', 24, 48], 'document' => ['N° Doc.', 78, 94], 'date' => ['Data', 180, 36],
        'history' => ['Histórico', 220, 440],
    ];

    private const DETAILED = [
        'date' => ['Data', 22, 38], 'document' => ['N° Doc.', 64, 64], 'number' => ['N° Oper.', 134, 40],
        'other' => ['Outra conta', 178, 138], 'account' => ['Conta', 322, 138], 'history' => ['Histórico', 466, 210],
    ];

    private const SUMMARY = [
        'date' => ['Data', 22, 36], 'number' => ['N° Oper.', 61, 45], 'account' => ['Conta', 111, 150],
        'history' => ['Histórico', 268, 165],
    ];

    /**
     * @param  list<array<string,mixed>>  $accounts
     * @param  int  $omitted  Contas do filtro sem nenhuma linha, que ficam fora dos saldos
     */
    public function render(
        MovementReportLayout $layout,
        ReportIdentity $identity,
        ListMovementsData $filters,
        StatementFilterData $period,
        array $accounts,
        int $omitted,
        bool $balance,
        string $userName,
    ): string {
        $pdf = new PdfDocument($layout->title(), $layout !== MovementReportLayout::Summary);
        $canvas = new DocumentCanvas($pdf, 0, $pdf->height - 34, static function () use ($pdf): float {
            $pdf->addPage();

            return 20;
        });
        $pdf->addPage();
        $canvas->top = ReportHeader::draw($pdf, $identity) + 6;
        $canvas->text(DocumentCanvas::LEFT, $layout->title(), 12, true);
        $canvas->top += 16;
        $canvas->paragraph($this->filters($filters, $period, $accounts), $layout === MovementReportLayout::Summary ? 8 : 10);
        $hidden = array_sum(array_column($accounts, 'hidden'));
        if ($balance && $hidden > 0) {
            $canvas->paragraph('O saldo é o real de cada conta e inclui '.($hidden === 1 ? '1 movimento que não está'
                : number_format($hidden, 0, ',', '.').' movimentos que não estão').' nesta lista. O Extrato mostra todos.', 8);
        }

        if ($balance && $omitted > 0 && $accounts !== []) {
            $canvas->paragraph(($omitted === 1 ? '1 conta sem movimentação nesta lista não entra' : $omitted.' contas sem movimentação nesta lista não entram')
                .' nos saldos. Veja o total da empresa em Contas financeiras.', 8);
        }

        $before = $period->from->subDay();
        $canvas->top += 24;
        if ($balance && $accounts !== []) {
            $this->balances($canvas, 'Saldo anterior em '.$before->format('d/m/Y'), $accounts, 'opening', $omitted === 0);
            $canvas->top += 26;
        }
        $this->headings($canvas, $layout, $balance);
        foreach ($accounts as $account) {
            $this->account($canvas, $layout, $account, $before, $balance);
        }
        if (array_merge(...array_column($accounts, 'rows')) === []) {
            $canvas->top += 10;
            $canvas->text(self::LEFT, 'Nenhuma movimentação encontrada.', 8);
        }
        if ($balance && $accounts !== []) {
            $canvas->ensure(70);
            $canvas->top += 30;
            $this->balances($canvas, 'Saldo final em '.$period->to->format('d/m/Y'), $accounts, 'closing', $omitted === 0);
        }

        return $pdf->output(ReportHeader::footer($userName));
    }

    /** @param list<array<string,mixed>> $accounts */
    private function filters(ListMovementsData $filters, StatementFilterData $period, array $accounts): string
    {
        $options = [
            'Período entre '.$period->from->format('d/m/Y').' até '.$period->to->format('d/m/Y'),
            'Contas: '.($filters->accountIds === [] ? 'todas' : implode(', ', array_column($accounts, 'name'))),
            'Inativas: '.($filters->withInactive ? 'Sim' : 'Não'), 'Estornos: '.($filters->withReversals ? 'Sim' : 'Não'),
            ...($filters->kind === '' ? [] : ['Tipo: '.OperationKind::from($filters->kind)->label()]),
            ...($filters->search === '' ? [] : ['Busca: '.$filters->search]),
        ];

        return '['.implode('][', $options).']';
    }

    /**
     * Saldo de cada conta e, quando nenhuma ficou de fora, a soma deles: uma soma parcial pareceria o total da empresa.
     *
     * @param  list<array<string,mixed>>  $accounts
     */
    private function balances(DocumentCanvas $canvas, string $title, array $accounts, string $key, bool $sum): void
    {
        $canvas->text(41, $title, 8);
        $canvas->top += 14;
        foreach ($accounts as $account) {
            if ($canvas->ensure(24)) {
                $canvas->text(41, $title.' (continuação)', 8);
                $canvas->top += 14;
            }
            $name = $this->wrap($account['name'].':', 320);
            foreach ($name as $index => $line) {
                $canvas->pdf->text(457, $canvas->top + $index * self::LINE, $line, 8, false, true);
            }
            $canvas->text(546, $this->money(Money::of($account[$key])), 8, false, true);
            $canvas->top += 12 + (count($name) - 1) * self::LINE;
        }
        if (! $sum || count($accounts) < 2) {
            return;
        }
        $canvas->pdf->line(461, $canvas->top - 8, 546, $canvas->top - 8);
        $canvas->top += 2;
        $canvas->text(457, 'Soma das contas:', 8, false, true);
        $canvas->text(546, $this->money(Money::sum(array_map(Money::of(...), array_column($accounts, $key)))), 8, false, true);
    }

    private function headings(DocumentCanvas $canvas, MovementReportLayout $layout, bool $balance): void
    {
        [$value, $last] = $this->amounts($canvas, $balance);
        $canvas->top += 10;
        foreach ($this->columns($layout) as [$label, $x]) {
            $canvas->text($x, $label, 8, true);
        }
        $canvas->text($value, 'Valor', 8, true, true);
        if ($balance) {
            $canvas->text($last, 'Saldo', 8, true, true);
        }
        $canvas->top += 4.5;
        if ($layout !== MovementReportLayout::Standard) {
            $canvas->pdf->line(self::LEFT, $canvas->top, $last, $canvas->top);
        }
        $canvas->top += 1;
    }

    /** @param array<string,mixed> $account */
    private function account(DocumentCanvas $canvas, MovementReportLayout $layout, array $account, CarbonImmutable $before, bool $balance): void
    {
        $standard = $layout === MovementReportLayout::Standard;
        $opening = Money::of($account['opening']);
        /** @var list<array<string,mixed>> $lines */
        $lines = array_map(fn (array $row): array => [
            'date' => CarbonImmutable::parse($row['date'])->format('d/m/y'), 'number' => (string) $row['number'],
            'document' => (string) $row['document'], 'other' => (string) $row['counterparty'], 'account' => $account['name'],
            'history' => $this->history($row, $layout), 'amount' => Money::of($row['amount']), 'balance' => Money::of($row['balance']),
        ], $account['rows']);
        if ($balance) {
            $lines = [['date' => $before->format('d/m/y'), 'account' => $account['name'], 'history' => 'SALDO ANTERIOR',
                'amount' => $opening, 'balance' => $opening], ...$this->explained($lines, $account, $opening)];
        }

        foreach ($lines as $index => $line) {
            $cells = [];
            foreach ($this->columns($layout) as $key => [, , $width]) {
                $cells[$key] = $this->wrap($line[$key] ?? '', $width);
            }
            $height = ($standard ? 13 : 12) + (max(1, ...array_values(array_map(count(...), $cells))) - 1) * self::LINE;
            // O nome da conta nunca fica sozinho no fim da página.
            $broke = $canvas->ensure($height + ($index === 0 ? 30 : 0));
            if ($broke) {
                $this->headings($canvas, $layout, $balance);
            }
            if ($standard && ($broke || $index === 0)) {
                $this->group($canvas, $account, $index > 0, $balance);
            }
            $this->row($canvas, $layout, $line, $cells, $height, $index % 2 === ($balance ? 1 : 0), $balance);
        }
        $canvas->top += $standard ? 8 : 0;
    }

    /**
     * O saldo é o real da conta. Onde ele muda por movimento que não está na lista, entra uma linha com a diferença, para
     * a conta fechar no papel.
     *
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,mixed>  $account
     * @return list<array<string,mixed>>
     */
    private function explained(array $lines, array $account, Money $balance): array
    {
        $found = [];
        $other = static fn (Money $amount, Money $total): array => ['date' => '', 'account' => $account['name'],
            'history' => 'OUTROS MOVIMENTOS DA CONTA, VALOR LÍQUIDO. DETALHES NO EXTRATO', 'amount' => $amount, 'balance' => $total];
        foreach ($lines as $line) {
            $start = $line['balance']->minus($line['amount']);
            if (! $start->minus($balance)->isZero()) {
                $found[] = $other($start->minus($balance), $start);
            }
            $found[] = $line;
            $balance = $line['balance'];
        }
        $closing = Money::of($account['closing']);

        return $closing->minus($balance)->isZero() ? $found : [...$found, $other($closing->minus($balance), $closing)];
    }

    /** @param array<string,mixed> $account */
    private function group(DocumentCanvas $canvas, array $account, bool $continued, bool $balance): void
    {
        [, $last] = $this->amounts($canvas, $balance);
        $canvas->pdf->box(self::LEFT, $canvas->top, $last + 1 - self::LEFT, 14);
        $canvas->top += 10;
        $canvas->text(24, $account['name'].($continued ? ' (continuação)' : ''), 8, true);
        if ($balance) {
            $canvas->text($last - 13, $this->money(Money::of($account['closing'])), 8, false, true);
        }
        $canvas->top += 4.5;
    }

    /**
     * @param  array<string,mixed>  $line
     * @param  array<string,non-empty-list<string>>  $cells
     */
    private function row(DocumentCanvas $canvas, MovementReportLayout $layout, array $line, array $cells, float $height, bool $striped, bool $balance): void
    {
        [$value, $last] = $this->amounts($canvas, $balance);
        $top = $canvas->top;
        if ($striped) {
            $canvas->pdf->band(self::LEFT, $top, $last + 1 - self::LEFT, $height - ($layout === MovementReportLayout::Standard ? 1 : 0));
        }
        $canvas->top += 9;
        foreach ($this->columns($layout) as $key => [, $x]) {
            foreach ($cells[$key] as $index => $text) {
                $canvas->pdf->text($x, $canvas->top + $index * self::LINE, $text, 8);
            }
        }
        foreach ([[$value, $line['amount']], ...($balance ? [[$last, $line['balance']]] : [])] as [$x, $money]) {
            $canvas->text($x - 13, $this->money($money), 8, false, true);
            $canvas->text($x, $money->isNegative() ? 'D' : 'C', 8, false, true);
        }
        $canvas->top = $top + $height;
    }

    /** @param array<string,mixed> $row */
    private function history(array $row, MovementReportLayout $layout): string
    {
        $detailed = $layout === MovementReportLayout::Detailed;
        $undone = $row['original_id'] !== null;
        // No estorno o valor volta pelo caminho contrário ao da transferência.
        $way = Money::of($row['amount'])->isNegative() !== $undone ? ' para ' : ' de ';
        $text = $row['type'].($detailed || $row['kind'] !== OperationKind::Transfer->value ? '' : $way.$row['counterparty']);
        $description = (string) ($row['description'] ?? '');
        if ($layout === MovementReportLayout::Summary) {
            return $text.($row['reversed_by'] === null ? '' : ' (estornada)');
        }

        return implode('. ', array_filter([
            $text.($description === '' ? '' : ': '.$description), $detailed && filled($row['reason']) ? 'Motivo: '.$row['reason'] : '',
            $row['reversed_by'] === null ? '' : 'Estornada pela operação '.$row['reversed_by'],
            $undone ? 'Desfaz a operação '.$row['original_number'] : '',
        ], filled(...)));
    }

    /** @return array<string,array{string,int,int}> */
    private function columns(MovementReportLayout $layout): array
    {
        return match ($layout) {
            MovementReportLayout::Detailed => self::DETAILED,
            MovementReportLayout::Summary => self::SUMMARY,
            default => self::STANDARD,
        };
    }

    /** @return array{int,int} Borda direita do valor e da última coluna. Sem saldo, o valor ocupa a última. */
    private function amounts(DocumentCanvas $canvas, bool $balance): array
    {
        $last = $canvas->pdf->width - 21;
        $gap = $canvas->pdf->width > PdfDocument::WIDTH ? 77 : 69;

        return [$balance ? $last - $gap : $last, $last];
    }

    /** Sem o símbolo: a coluna inteira é em reais. */
    private function money(Money $value): string
    {
        return (string) preg_replace('/R\$\s*/u', '', $value->formatted());
    }

    /** @return non-empty-list<string> */
    private function wrap(string $text, float $width): array
    {
        return PdfDocument::wrap(PdfDocument::encode($text), $width, 8);
    }
}
