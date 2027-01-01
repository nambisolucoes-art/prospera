<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use Illuminate\Validation\ValidationException;

/** Lista de participantes do STR publicada pelo Banco Central, em CSV. */
final class BankCatalogFile
{
    private const HEADER = ['ISPB', 'Nome_Reduzido', 'Número_Código'];

    /** @return array<array-key,array{code:?string,name:string,short_name:string}> Por ISPB. */
    public static function parse(string $contents): array
    {
        $lines = preg_split('/\R/', trim(preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? '')) ?: [];
        $header = str_getcsv((string) array_shift($lines), escape: '');
        if (array_slice($header, 0, 3) !== self::HEADER || ($header[5] ?? '') !== 'Nome_Extenso') {
            throw ValidationException::withMessages(['file' => 'O cabeçalho do arquivo não é o da lista do STR.']);
        }

        $rows = [];
        foreach ($lines as $line) {
            $columns = str_getcsv($line, escape: '');
            [$ispb, $short, $code] = [trim($columns[0] ?? ''), trim($columns[1] ?? ''), trim($columns[2] ?? '')];
            // Sem código, ou com código 0, são sistemas do Banco Central, e não bancos.
            if (preg_match('/^\d{8}$/', $ispb) !== 1 || preg_match('/^\d{1,3}$/', $code) !== 1 || (int) $code === 0) {
                continue;
            }
            $rows[$ispb] = [
                'code' => str_pad($code, 3, '0', STR_PAD_LEFT),
                'name' => mb_substr(trim($columns[5] ?? '') ?: $short, 0, 160),
                'short_name' => mb_substr($short, 0, 80),
            ];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'O arquivo não tem bancos.']);
        }

        return $rows;
    }
}
