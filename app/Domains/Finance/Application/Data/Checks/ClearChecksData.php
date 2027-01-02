<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class ClearChecksData
{
    private function __construct(
        public CheckBatch $batch,
        public CarbonImmutable $effectiveOn,
        public ?string $reference,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...CheckBatch::rules(),
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:60'],
        ], [
            ...CheckBatch::messages(),
            'effective_on' => 'Informe a data da compensação.',
            'reference' => 'Use até 60 caracteres.',
        ])->validate();

        return new self(
            CheckBatch::from($values),
            CarbonImmutable::parse($values['effective_on']),
            $values['reference'] ?? null,
        );
    }
}
