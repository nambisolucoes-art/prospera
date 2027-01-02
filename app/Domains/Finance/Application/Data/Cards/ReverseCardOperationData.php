<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;

/** Estorno de um depósito, de uma carga de recebíveis ou de um faturamento. */
final readonly class ReverseCardOperationData
{
    private function __construct(
        public string $reason,
        public string $submissionKey,
        public bool $acknowledged,
        public bool $withAdjustments,
        public ?Money $extras,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
            'with_adjustments' => ['sometimes', 'boolean'],
            // Faturamento: valor acrescentado ao título depois, que a pessoa viu que será cancelado junto.
            'extras' => ['nullable', 'string', EntryInput::MONEY],
        ], [
            'extras' => 'Recarregue a página e tente de novo.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            $values['reason'],
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
            (bool) ($values['with_adjustments'] ?? false),
            isset($values['extras']) ? Money::of($values['extras']) : null,
        );
    }
}
