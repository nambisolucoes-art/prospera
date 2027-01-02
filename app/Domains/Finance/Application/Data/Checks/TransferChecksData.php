<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class TransferChecksData
{
    private function __construct(
        public CheckBatch $batch,
        public int $financialAccountId,
        public CarbonImmutable $effectiveOn,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...CheckBatch::rules(),
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
        ], [
            ...CheckBatch::messages(),
            'financial_account_id' => 'Selecione a conta de destino.',
            'effective_on' => 'Informe a data da transferência.',
        ])->validate();

        return new self(
            CheckBatch::from($values),
            (int) $values['financial_account_id'],
            CarbonImmutable::parse($values['effective_on']),
        );
    }
}
