<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class ReturnChecksData
{
    /** @param bool $toPortfolio O cheque volta para a carteira e o título segue quitado. Falso reabre o título */
    private function __construct(
        public CheckBatch $batch,
        public CarbonImmutable $effectiveOn,
        public string $reason,
        public bool $toPortfolio,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...CheckBatch::rules(),
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'outcome' => ['required', 'in:portfolio,reopen'],
        ], [
            ...CheckBatch::messages(),
            'effective_on' => 'Informe a data da devolução.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'outcome' => 'Escolha o destino do cheque.',
        ])->validate();

        return new self(
            CheckBatch::from($values),
            CarbonImmutable::parse($values['effective_on']),
            $values['reason'],
            $values['outcome'] === 'portfolio',
        );
    }
}
