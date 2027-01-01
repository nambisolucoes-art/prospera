<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/** CSV com ponto e vírgula e marca UTF-8, o formato que planilhas em português abrem com acentos e colunas certas. */
final class CsvFile
{
    /** @var resource Passa para o disco quando cresce, sem ocupar a memória do servidor. */
    private $file;

    /** @param list<string> $headings */
    public function __construct(array $headings)
    {
        $file = fopen('php://temp', 'r+');
        if ($file === false) {
            throw new RuntimeException('Não foi possível preparar o CSV.');
        }
        $this->file = $file;
        fwrite($this->file, "\xEF\xBB\xBF");
        $this->write($headings);
    }

    /** @param list<string> $values */
    public function write(array $values): void
    {
        fputcsv($this->file, $values, ';', '"', '', "\r\n");
    }

    /** Um texto iniciado por estes sinais seria executado como fórmula pela planilha. */
    public static function text(?string $value): string
    {
        return preg_match('/\A[=+\-@\t\r]/', (string) $value) === 1 ? "'".$value : (string) $value;
    }

    /** @return resource */
    public function stream()
    {
        rewind($this->file);

        return $this->file;
    }
}
