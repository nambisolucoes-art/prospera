<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class LoseChecksData
{
    private function __construct(public CheckBatch $batch, public CarbonImmutable $effectiveOn, public string $reason) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...CheckBatch::rules(),
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            ...CheckBatch::messages(),
            'effective_on' => 'Informe a data da perda.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
        ])->validate();

        return new self(CheckBatch::from($values), CarbonImmutable::parse($values['effective_on']), $values['reason']);
    }
}
