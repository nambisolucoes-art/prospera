<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\DTOs;

use App\Domains\Finance\Domain\Enums\CardKind;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;

final readonly class PaymentMethodDTO
{
    public function __construct(
        public string $name,
        public ?SettlementBehavior $receiptBehavior,
        public ?SettlementBehavior $paymentBehavior,
        public ?CardKind $cardKind = null,
    ) {}
}
