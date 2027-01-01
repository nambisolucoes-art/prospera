<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Settlements;

use Illuminate\Support\Facades\Validator;

final readonly class CreateSettlementData
{
    private function __construct(
        public SettlementInput $settlement,
        public int $version,
        public string $submissionKey,
        public bool $acknowledged,
        public ?int $replacesId,
        public ?string $replaceReason,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'settlement' => ['required', 'array'],
            ...SettlementInput::rules(),
            'version' => ['required', 'integer', 'min:1'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
            'replaces_id' => ['nullable', 'integer', 'min:1'],
            'replace_reason' => ['nullable', 'required_with:replaces_id', 'string', 'min:5', 'max:500'],
        ], [
            ...SettlementInput::messages(),
            'submission_key' => 'Recarregue a página e tente de novo.',
            'replace_reason' => 'Explique o motivo da correção, com ao menos 5 caracteres.',
        ])->validate();

        return new self(
            SettlementInput::from($values['settlement']),
            (int) $values['version'],
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
            isset($values['replaces_id']) ? (int) $values['replaces_id'] : null,
            $values['replace_reason'] ?? null,
        );
    }
}
