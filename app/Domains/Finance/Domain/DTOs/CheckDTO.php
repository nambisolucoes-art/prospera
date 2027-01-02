<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\DTOs;

use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Support\Money;
use Carbon\CarbonImmutable;

final readonly class CheckDTO
{
    public function __construct(
        public CheckKind $kind,
        public CarbonImmutable $registeredOn,
        public CarbonImmutable $goodOn,
        public int $financialAccountId,
        public string $number,
        public string $holder,
        public Money $amount,
        public ?int $bankId = null,
        public ?string $branch = null,
        public ?string $accountNumber = null,
    ) {}
}
