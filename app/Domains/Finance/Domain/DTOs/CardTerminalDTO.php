<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\DTOs;

use App\Support\Money;

final readonly class CardTerminalDTO
{
    /** @param list<array{modality:string,from:int,to:int,points:int}> $rates */
    public function __construct(
        public string $name,
        public ?string $number,
        public int $settlementAccountId,
        public ?int $planId,
        public int $debitDays,
        public string $firstUnit,
        public int $firstCount,
        public string $nextUnit,
        public int $nextCount,
        public bool $feesEnabled,
        public Money $fixedFee,
        public array $rates,
        public ?int $supplierId,
        public ?int $feeItemId,
        public ?int $feeMethodId,
    ) {}

    public function hasFee(): bool
    {
        return $this->feesEnabled
            && ($this->fixedFee->isPositive() || array_any($this->rates, static fn (array $rate): bool => $rate['points'] > 0));
    }
}
