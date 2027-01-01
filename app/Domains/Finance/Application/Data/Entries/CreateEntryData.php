<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use Illuminate\Support\Facades\Validator;

final readonly class CreateEntryData
{
    private function __construct(
        public EntryInput $entry,
        public ?SettlementInput $settlement,
        public string $submissionKey,
        public bool $acknowledged,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...EntryInput::rules(),
            'settlement' => ['nullable', 'array'],
            ...SettlementInput::rules(),
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
        ], [
            ...EntryInput::messages(),
            ...SettlementInput::messages(),
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            EntryInput::from($values),
            isset($values['settlement']) ? SettlementInput::from($values['settlement']) : null,
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
        );
    }
}
