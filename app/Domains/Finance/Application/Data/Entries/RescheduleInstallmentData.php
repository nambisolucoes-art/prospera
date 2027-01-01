<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class RescheduleInstallmentData
{
    private function __construct(
        public CarbonImmutable $dueOn,
        public bool $correction,
        public string $reason,
        public int $version,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'due_on' => ['required', 'date_format:Y-m-d'],
            'correction' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
        ], [
            'due_on' => 'Informe o novo vencimento.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
        ])->validate();

        return new self(
            CarbonImmutable::parse($values['due_on']),
            (bool) ($values['correction'] ?? false),
            $values['reason'],
            (int) $values['version'],
        );
    }
}
