<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Reports;

use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use RuntimeException;

/** CSV com ponto e vírgula e marca UTF-8, o formato que planilhas em português abrem com acentos e colunas certas. */
final readonly class FinancialRegistryCsv
{
    /** @param list<FinancialRegistryRow> $rows */
    public function render(FinancialReferenceKind $kind, array $rows): string
    {
        $file = fopen('php://temp', 'r+');
        if ($file === false) {
            throw new RuntimeException('Não foi possível preparar o CSV.');
        }

        $plan = $kind === FinancialReferenceKind::Plan;
        fwrite($file, "\xEF\xBB\xBF");
        $this->write($file, [
            'Código', 'Descrição', 'Nível', 'Tipo', ...($plan ? ['Natureza', 'Classificação'] : []), 'Situação',
        ]);

        foreach ($rows as $row) {
            $this->write($file, [
                $row->code,
                // Um nome iniciado por estes sinais seria executado como fórmula pela planilha.
                preg_match('/\A[=+\-@\t\r]/', $row->name) === 1 ? "'".$row->name : $row->name,
                (string) $row->level,
                $row->type(),
                ...($plan ? [$row->natureLabel(), $row->classification?->label() ?? ''] : []),
                $row->situation(),
            ]);
        }

        rewind($file);
        $csv = (string) stream_get_contents($file);
        fclose($file);

        return $csv;
    }

    /**
     * @param  resource  $file
     * @param  list<string>  $values
     */
    private function write($file, array $values): void
    {
        fputcsv($file, $values, ';', '"', '', "\r\n");
    }
}
