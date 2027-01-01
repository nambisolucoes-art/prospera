<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use Illuminate\Support\Facades\Validator;

final readonly class CancelEntryData
{
    private function __construct(
        public string $reason,
        public int $version,
        public ?string $freightEntryAction,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
            'freight_entry_action' => ['nullable', 'in:keep,cancel'],
        ], [
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
        ])->validate();

        return new self(
            $values['reason'],
            (int) $values['version'],
            $values['freight_entry_action'] ?? null,
        );
    }
}
