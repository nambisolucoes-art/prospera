<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Reports;

use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Contacts\ContactList;
use App\Support\IanaTimezone;
use App\Support\Pdf\PdfDocument;
use App\Support\TaxDocument;
use Carbon\CarbonImmutable;

/** Plano de contas ou centros de custos em A4: uma caixa por raiz e os descendentes em linhas alternadas. */
final readonly class FinancialRegistryPdf
{
    private const LEFT = 20;

    private const RIGHT = 575;

    private const BOTTOM = 803;

    private const ROW = 14;

    private const LINE = 10;

    private const WEEKDAYS = [
        'Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado',
    ];

    /** @param list<FinancialRegistryRow> $rows */
    public function render(
        FinancialReferenceKind $kind,
        array $rows,
        Client $account,
        string $userName,
        string $search,
    ): string {
        $plan = $kind === FinancialReferenceKind::Plan;
        $title = $plan ? 'Plano de Contas' : 'Centros de Custos';
        $pdf = new PdfDocument($title);
        $pdf->addPage();
        $top = $this->header($pdf, $plan, $title, count($rows), $account, $search);

        $root = null;
        $descendants = 0;
        foreach ($rows as $row) {
            if ($row->level === 1) {
                $top = $this->total($pdf, $top, $descendants, $root, $plan);
                $root = $row;
                $descendants = 0;
                if ($top + 29 > self::BOTTOM) {
                    $pdf->addPage();
                    $top = self::LEFT;
                }
                $top = $this->root($pdf, $top, $row, $plan);

                continue;
            }

            $indent = 43 + min($row->level - 2, 12) * 10;
            $typeColumn = $plan ? 352 : 440;
            $bold = ! $row->analytical;
            $lines = PdfDocument::wrap(
                PdfDocument::encode($row->code.' - '.$row->name),
                $typeColumn - 8 - $indent,
                8,
                $bold,
            );
            $height = self::ROW + (count($lines) - 1) * self::LINE;
            if ($top + $height > self::BOTTOM) {
                $pdf->addPage();
                $top = $root === null ? self::LEFT : $this->root($pdf, self::LEFT, $root, $plan);
            }

            if ($descendants % 2 === 0) {
                $pdf->band(self::LEFT, $top, self::RIGHT - self::LEFT, $height);
            }
            foreach ($lines as $index => $line) {
                $pdf->text($indent, $top + 9.77 + $index * self::LINE, $line, 8, $bold);
            }
            $this->columns($pdf, $top + 9.77, $row, $plan);
            $top += $height;
            $descendants++;
        }
        $this->total($pdf, $top, $descendants, $root, $plan);

        if ($rows === []) {
            $pdf->text(43, $top + 9.77, PdfDocument::encode('Nenhum registro encontrado.'), 8);
        }

        return $pdf->output(PdfDocument::encode($this->footer($userName)));
    }

    private function header(
        PdfDocument $pdf,
        bool $plan,
        string $title,
        int $count,
        Client $account,
        string $search,
    ): float {
        $pdf->png(resource_path('reports/prospera.png'), self::LEFT, 20, 89, 60);
        $baseline = 29.28;
        foreach ($this->identification($account) as $text) {
            foreach (PdfDocument::wrap(PdfDocument::encode($text), self::RIGHT - 120, 10) as $line) {
                $pdf->text(120, $baseline, $line, 10);
                $baseline += 11.64;
            }
        }

        $baseline = max(95.46, $baseline + 8);
        $pdf->text(self::LEFT, $baseline, PdfDocument::encode($title), 10, true);
        $baseline += 13.82;
        $filters = '[ Busca: '.($search === '' ? 'Todos' : $search).' ]  [ Registros: '.$count.' ]';
        foreach (PdfDocument::wrap(PdfDocument::encode($filters), self::RIGHT - self::LEFT, 10) as $line) {
            $pdf->text(self::LEFT, $baseline, $line, 10);
            $baseline += 11.64;
        }

        $baseline += 20;
        $pdf->text(self::LEFT, $baseline, $plan ? 'Contas' : 'Centros', 10, true);
        $pdf->line(self::LEFT, $baseline + 6.22, self::RIGHT, $baseline + 6.22);
        $headings = $baseline + 16.34;
        $pdf->text(self::LEFT, $headings, PdfDocument::encode('Código e descrição'), 9, true);
        $pdf->text($plan ? 352 : 440, $headings, 'Tipo', 9, true);
        if ($plan) {
            $pdf->text(408, $headings, 'Natureza', 9, true);
        }
        $pdf->text(self::RIGHT, $headings, PdfDocument::encode('Situação'), 9, true, true);

        return $headings + 11.38;
    }

    private function root(PdfDocument $pdf, float $top, FinancialRegistryRow $row, bool $plan): float
    {
        $lines = PdfDocument::wrap(
            PdfDocument::encode($row->code.' - '.$row->name),
            ($plan ? 352 : 440) - 33,
            9,
            true,
        );
        $height = 12 + (count($lines) - 1) * self::LINE;
        $pdf->box(self::LEFT, $top, self::RIGHT - self::LEFT, $height);
        foreach ($lines as $index => $line) {
            $pdf->text(25, $top + 9.12 + $index * self::LINE, $line, 9, true);
        }
        $this->columns($pdf, $top + 8.9, $row, $plan);

        return $top + $height + 1;
    }

    private function columns(PdfDocument $pdf, float $baseline, FinancialRegistryRow $row, bool $plan): void
    {
        $pdf->text($plan ? 352 : 440, $baseline, PdfDocument::encode($row->type()), 8);
        if ($plan) {
            $nature = $row->natureLabel();
            if ($row->classification !== null) {
                $nature .= ': '.$row->classification->label();
            }
            $pdf->text(408, $baseline, PdfDocument::encode($nature), 8);
        }
        $pdf->text(self::RIGHT - 3, $baseline, $row->situation(), 8, false, true);
    }

    private function total(
        PdfDocument $pdf,
        float $top,
        int $descendants,
        ?FinancialRegistryRow $root,
        bool $plan,
    ): float {
        if ($descendants === 0) {
            return $top + 2;
        }
        if ($top + 10 > self::BOTTOM && $root !== null) {
            $pdf->addPage();
            $top = $this->root($pdf, self::LEFT, $root, $plan);
        }

        $pdf->line(358, $top + 0.5, self::RIGHT, $top + 0.5);
        $pdf->text(301, $top + 8.43, 'Total Grupo:', 8);
        $pdf->text(
            self::RIGHT - 3,
            $top + 8.43,
            $descendants === 1 ? '1 registro' : $descendants.' registros',
            8,
            false,
            true,
        );

        return $top + 16;
    }

    /** @return list<string> */
    private function identification(Client $account): array
    {
        $details = $account->details ?? [];
        $address = is_array($details['address'] ?? null) ? $details['address'] : [];
        $street = implode(', ', array_filter([
            $address['street'] ?? null, $address['number'] ?? null, $address['complement'] ?? null,
        ], filled(...)));
        $postalCode = preg_replace('/\A(\d{5})(\d{3})\z/', '$1-$2', (string) ($address['postal_code'] ?? ''));
        $place = implode(' - ', array_filter([
            $street, $address['neighborhood'] ?? null, $postalCode, $address['city'] ?? null, $address['state'] ?? null,
        ], filled(...)));

        $number = (string) $account->getAttribute('document');
        $document = TaxDocument::cnpj($number) ?? TaxDocument::cpf($number);
        $contacts = is_array($details['contacts'] ?? null) ? $details['contacts'] : [];
        $phone = ContactList::formatPhone(ContactList::primaryPhone($contacts) ?? '');
        $contact = implode(' - ', array_filter([
            $document === null ? null : (strlen($number) === 11 ? 'CPF: ' : 'CNPJ: ').$document->formatted(),
            filled($phone) ? 'FONE: '.$phone : null,
        ]));

        return array_values(array_filter([(string) $account->getAttribute('name'), $place, $contact], filled(...)));
    }

    private function footer(string $userName): string
    {
        $now = CarbonImmutable::now(IanaTimezone::DEFAULT);

        return 'Impressão realizada pelo usuário '.$userName.' na '.self::WEEKDAYS[$now->dayOfWeek]
            .', '.$now->format('d/m/Y').' às '.$now->format('H:i').' (Horário de Brasília)';
    }
}
