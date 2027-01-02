<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\DTOs;

final readonly class CorporateCardDTO
{
    public function __construct(
        public string $name,
        public string $lastDigits,
        public ?int $brandId,
        public int $supplierId,
        public int $itemId,
        public int $closingDay,
        public int $dueDay,
        public ?int $paymentAccountId,
        public ?int $planId,
        public ?string $billDescription,
    ) {}
}
