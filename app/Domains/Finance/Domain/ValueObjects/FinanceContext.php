<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use Carbon\CarbonImmutable;

/** Empresa principal da conta e o dia de hoje no fuso dela. */
final readonly class FinanceContext
{
    public function __construct(
        public int $accountId,
        public int $companyId,
        public string $companyName,
        public ?string $companyDocument,
        public CarbonImmutable $today,
        public string $timezone = 'America/Sao_Paulo',
    ) {}
}
