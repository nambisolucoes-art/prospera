<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Domains\Finance\Application\Data\Checks\ListChecksData;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Support\Money;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;
use Carbon\CarbonImmutable;

/** Cheques em paisagem, com o total de cada situação no fim. */
final readonly class ChecksPdf
{
    private const COLUMNS = [
        ['Tipo', 0.07, false], ['Contraparte', 0.15, false], ['Titular', 0.14, false], ['Número', 0.08, false], ['Banco', 0.12, false],
        ['Agência', 0.06, false], ['Conta', 0.08, false], ['Bom para', 0.07, false], ['Situação', 0.09, false], ['Desde', 0.07, false],
        ['Valor', 0.07, true],
    ];

    private const DATES = ['good_on' => 'Bom para', 'registered_on' => 'Cadastro', 'status_on' => 'Data da situação'];

    /**
     * @param  list<array<string,mixed>>  $rows
     * @param  array{bank:?string,account:?string}  $names
     */
    public function render(ReportIdentity $identity, array $rows, ListChecksData $filters, array $names, string $userName): string
    {
        $pdf = new PdfDocument('Controle de cheques', true);
        $canvas = new DocumentCanvas($pdf, 0, $pdf->height - 36, static function () use ($pdf): float {
            $pdf->addPage();

            return 24;
        });
        $pdf->addPage();
        $canvas->top = ReportHeader::draw($pdf, $identity) + 6;
        $canvas->text(DocumentCanvas::LEFT, 'Controle de cheques', 12, true);
        $canvas->top += 18;
        $canvas->paragraph('['.implode('][', $this->filters($filters, $names)).']', 10);
        $canvas->top += 8;
        if ($rows === []) {
            $canvas->top += 9;
            $canvas->text(DocumentCanvas::LEFT + 3, 'Nenhum cheque encontrado.', 8);

            return $pdf->output(ReportHeader::footer($userName));
        }
        $date = static fn (string $value): string => CarbonImmutable::parse($value)->format('d/m/Y');
        $totals = [];
        $lines = [];
        foreach ($rows as $row) {
            $amount = Money::of($row['amount']);
            $totals[$row['status']] = ($totals[$row['status']] ?? Money::zero())->plus($amount);
            $lines[] = [
                $row['kind_label'], (string) $row['counterparty'], $row['holder'], $row['number'], (string) $row['bank'], (string) $row['branch'],
                (string) $row['account_number'], $date($row['good_on']), $row['status_label'], $date($row['status_on']), $this->money($amount),
            ];
        }
        $canvas->table(self::COLUMNS, $lines, 40);
        // Cada cheque está em uma situação só, e elas não se somam: o devolvido não vale como o que está em carteira.
        foreach (CheckStatus::cases() as $status) {
            if (isset($totals[$status->value])) {
                $canvas->ensure(14);
                $canvas->text($canvas->right() - 90, 'Total '.$status->label().':', 8, true, true);
                $canvas->text($canvas->right() - 3, $this->money($totals[$status->value]), 8, true, true);
                $canvas->top += 13;
            }
        }

        return $pdf->output(ReportHeader::footer($userName));
    }

    /**
     * @param  array{bank:?string,account:?string}  $names
     * @return list<string>
     */
    private function filters(ListChecksData $filters, array $names): array
    {
        $day = static fn (?CarbonImmutable $value): string => $value?->format('d/m/Y') ?? 'sempre';

        return array_values(array_filter([
            'Tipo: '.($filters->kind?->label() ?? 'Todos'), 'Situação: '.($filters->status?->label() ?? 'Todos'),
            $filters->bankId === null ? null : 'Banco: '.$names['bank'],
            $filters->accountId === null ? null : 'Conta atual: '.$names['account'],
            $filters->from === null && $filters->to === null ? null
                : self::DATES[$filters->dateBy].' de '.$day($filters->from).' até '.$day($filters->to),
            $filters->search === '' ? null : 'Busca: '.$filters->search,
        ]));
    }

    /** Sem o símbolo: a coluna inteira é em reais. */
    private function money(Money $value): string
    {
        return (string) preg_replace('/R\$\s*/u', '', $value->formatted());
    }
}
