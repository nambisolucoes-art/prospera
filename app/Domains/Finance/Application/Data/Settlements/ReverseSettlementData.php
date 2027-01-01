<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Settlements;

use Illuminate\Support\Facades\Validator;

final readonly class ReverseSettlementData
{
    private function __construct(
        public string $reason,
        public int $version,
        public string $submissionKey,
        public bool $acknowledged,
        public bool $withAdjustments,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
            'with_adjustments' => ['sometimes', 'boolean'],
        ], [
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            $values['reason'],
            (int) $values['version'],
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
            (bool) ($values['with_adjustments'] ?? false),
        );
    }
}
