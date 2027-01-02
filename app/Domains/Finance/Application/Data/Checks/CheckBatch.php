<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

/** Seleção e envio, iguais em todas as operações em lote. */
final readonly class CheckBatch
{
    public const LIMIT = 100;

    /** @param list<int> $ids A posição identifica o campo de erro */
    private function __construct(public array $ids, public string $submissionKey, public bool $acknowledged) {}

    /** @param array<string,mixed> $values */
    public static function from(array $values): self
    {
        return new self(
            array_values(array_map(intval(...), $values['checks'])),
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'checks' => ['required', 'array', 'min:1', 'max:'.self::LIMIT],
            'checks.*' => ['required', 'integer', 'min:1', 'distinct'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'checks' => 'Selecione de 1 a '.self::LIMIT.' cheques.', 'checks.*.distinct' => 'O mesmo cheque foi enviado duas vezes.',
            'checks.*' => 'Selecione um cheque válido.', 'submission_key' => 'Recarregue a página e tente de novo.',
        ];
    }
}
