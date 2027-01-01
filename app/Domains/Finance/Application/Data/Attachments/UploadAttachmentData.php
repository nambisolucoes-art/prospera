<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Attachments;

use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Arquivo recebido para um lançamento. O tipo vem do conteúdo, nunca do nome nem do que o navegador declarou. */
final readonly class UploadAttachmentData
{
    private function __construct(
        public string $source,
        public string $name,
        public string $mime,
        public int $bytes,
        public string $sha256,
    ) {}

    /** @throws ValidationException */
    public static function fromFile(?UploadedFile $file): self
    {
        if ($file === null) {
            throw self::refused('Escolha um arquivo de até 5 MB.');
        }
        if (! $file->isValid()) {
            throw self::refused(match ($file->getError()) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'O arquivo passa de 5 MB.',
                UPLOAD_ERR_PARTIAL => 'O envio foi interrompido. Tente de novo.',
                default => 'Não foi possível receber o arquivo. Tente de novo.',
            });
        }
        $source = (string) $file->getRealPath();
        $bytes = (int) filesize($source);
        if ($bytes === 0) {
            throw self::refused('O arquivo está vazio.');
        }
        if ($bytes > FinancialEntryAttachment::MAX_BYTES) {
            throw self::refused('O arquivo passa de 5 MB.');
        }
        $mime = self::contentType($source);
        if ($mime === null) {
            throw self::refused('Envie um PDF ou uma imagem JPG, PNG ou WebP.');
        }

        return new self($source, self::name($file->getClientOriginalName(), FinancialEntryAttachment::TYPES[$mime]), $mime,
            $bytes, (string) hash_file('sha256', $source));
    }

    private static function contentType(string $source): ?string
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($source);
        if (! array_key_exists($mime, FinancialEntryAttachment::TYPES)) {
            return null;
        }
        if ($mime === 'application/pdf') {
            return str_starts_with((string) file_get_contents($source, length: 5), '%PDF-') ? $mime : null;
        }
        $image = @getimagesize($source);

        return $image !== false && $image['mime'] === $mime ? $mime : null;
    }

    /** Nome de exibição: sem caminho nem caracteres de controle, com a extensão do tipo reconhecido. */
    private static function name(string $original, string $extension): string
    {
        $base = basename(str_replace('\\', '/', mb_scrub($original, 'UTF-8')));
        $base = preg_replace('/[\p{C}\/\\\\"<>|:*?]+/u', ' ', $base) ?? '';
        $base = trim(preg_replace('/\.(pdf|jpe?g|png|webp)$/i', '', trim(preg_replace('/\s+/u', ' ', $base) ?? '')) ?? '', " .\t");

        return mb_substr($base === '' ? 'Anexo' : $base, 0, 140).'.'.$extension;
    }

    private static function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
