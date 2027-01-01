<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Banks;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Arquivo CSV da lista de participantes do STR. O conteúdo é conferido na leitura. */
final readonly class SyncBankCatalogData
{
    private function __construct(public string $contents) {}

    public static function fromFile(?UploadedFile $file): self
    {
        if ($file === null || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'Escolha o arquivo CSV da lista do STR.']);
        }
        if ((int) $file->getSize() > 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'O arquivo passa de 1 MB.']);
        }
        $contents = (string) file_get_contents((string) $file->getRealPath());
        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => 'O cabeçalho do arquivo não é o da lista do STR.']);
        }

        return new self($contents);
    }
}
