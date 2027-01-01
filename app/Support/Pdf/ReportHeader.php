<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use App\Support\Contacts\ContactList;
use App\Support\IanaTimezone;
use App\Support\TaxDocument;
use Carbon\CarbonImmutable;

/** Cabeçalho e rodapé comuns dos relatórios: logotipo, identificação de quem emite e quem imprimiu. */
final readonly class ReportHeader
{
    private const WEEKDAYS = [
        'Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado',
    ];

    /**
     * @param  array<string,mixed>  $address
     * @param  array<int,array<string,mixed>>  $contacts
     * @return list<string>
     */
    public static function identification(string $name, string $number, array $address, array $contacts): array
    {
        $street = implode(', ', array_filter([
            $address['street'] ?? null, $address['number'] ?? null, $address['complement'] ?? null,
        ], filled(...)));
        $postalCode = preg_replace('/\A(\d{5})(\d{3})\z/', '$1-$2', (string) ($address['postal_code'] ?? ''));
        $place = implode(' - ', array_filter([
            $street, $address['neighborhood'] ?? null, $postalCode, $address['city'] ?? null, $address['state'] ?? null,
        ], filled(...)));
        $document = TaxDocument::cnpj($number) ?? TaxDocument::cpf($number);
        $phone = ContactList::formatPhone(ContactList::primaryPhone($contacts) ?? '');
        $contact = implode(' - ', array_filter([
            $document === null ? null : (TaxDocument::cpf($number) !== null ? 'CPF: ' : 'CNPJ: ').$document->formatted(),
            filled($phone) ? 'FONE: '.$phone : null,
        ]));

        return array_values(array_filter([$name, $place, $contact], filled(...)));
    }

    /**
     * Desenha o logotipo e a identificação.
     *
     * @return float Linha de base seguinte.
     */
    public static function draw(PdfDocument $pdf, ReportIdentity $identity, float $top = 0): float
    {
        $pdf->png($identity->logo ?? resource_path('reports/prospera.png'), 20, $top + 20, 89, 60);
        $baseline = $top + 29.28;
        foreach ($identity->lines as $text) {
            foreach (PdfDocument::wrap(PdfDocument::encode($text), $pdf->width - 140, 10) as $line) {
                $pdf->text(120, $baseline, $line, 10);
                $baseline += 11.64;
            }
        }

        return max($top + 95.46, $baseline + 8);
    }

    /** Texto em Windows-1252, pronto para output(). */
    public static function footer(string $userName): string
    {
        $now = CarbonImmutable::now(IanaTimezone::DEFAULT);

        return PdfDocument::encode('Impressão realizada pelo usuário '.$userName.' na '.self::WEEKDAYS[$now->dayOfWeek]
            .', '.$now->format('d/m/Y').' às '.$now->format('H:i').' (Horário de Brasília)');
    }
}
