<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class DepositChecksData
{
    private function __construct(
        public CheckBatch $batch,
        public int $financialAccountId,
        public CarbonImmutable $effectiveOn,
        public ?string $reference,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...CheckBatch::rules(),
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:60'],
        ], [
            ...CheckBatch::messages(),
            'financial_account_id' => 'Selecione a conta bancária do depósito.',
            'effective_on' => 'Informe a data do depósito.',
            'reference' => 'Use até 60 caracteres.',
        ])->validate();

        return new self(
            CheckBatch::from($values),
            (int) $values['financial_account_id'],
            CarbonImmutable::parse($values['effective_on']),
            $values['reference'] ?? null,
        );
    }
}
