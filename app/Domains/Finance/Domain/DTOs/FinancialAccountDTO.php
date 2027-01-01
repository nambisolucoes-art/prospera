<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\DTOs;

final readonly class FinancialAccountDTO
{
    public function __construct(
        public string $name,
        public int $typeId,
        public ?int $bankId,
        public ?string $branch,
        public ?string $branchDigit,
        public ?string $number,
        public ?string $numberDigit,
        public ?int $planId,
        public bool $allowsNegative,
        public ?string $purpose = null,
        public ?string $bankReason = null,
        public bool $acknowledged = false,
    ) {}
}
