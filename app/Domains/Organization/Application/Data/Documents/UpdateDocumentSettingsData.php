<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Data\Documents;

use App\Domains\Organization\Domain\ValueObjects\ReceiptText;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Textos dos documentos. Vazio volta ao padrão. */
final readonly class UpdateDocumentSettingsData
{
    public const MAX_LINES = 5;

    private function __construct(public ?string $header, public ?string $receiptText) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        /** @var array{header?:string|null,receipt_text?:string|null} $data */
        $data = Validator::make($input, [
            'header' => ['present', 'nullable', 'string', 'max:500'], 'receipt_text' => ['present', 'nullable', 'string', 'max:1000'],
        ], [
            'header.max' => 'Use até 500 caracteres.', 'receipt_text.max' => 'Use até 1.000 caracteres.',
        ])->validate();
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $data['header'] ?? '') ?: []), filled(...)));
        $text = trim((string) preg_replace('/\s+/u', ' ', $data['receipt_text'] ?? ''));
        $errors = array_filter([
            'header' => count($lines) > self::MAX_LINES ? 'Use até '.self::MAX_LINES.' linhas.' : null,
            'receipt_text' => $text === '' ? null : ReceiptText::problem($text),
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new self($lines === [] ? null : implode("\n", $lines), $text === '' ? null : $text);
    }
}
