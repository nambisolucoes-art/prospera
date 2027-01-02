<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use Illuminate\Support\Facades\Validator;

final readonly class ReverseChecksData
{
    private function __construct(public CheckBatch $batch, public string $reason) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...CheckBatch::rules(),
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            ...CheckBatch::messages(),
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
        ])->validate();

        return new self(CheckBatch::from($values), $values['reason']);
    }
}
