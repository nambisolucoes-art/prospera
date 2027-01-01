<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Support\Money;

/** Uma forma já conferida, com os nomes da época. Sem conta financeira, não há movimento: é encontro de contas. */
final readonly class SettlementPayment
{
    /** @param array<string,mixed> $line */
    public function __construct(
        public Money $amount,
        public string $methodName,
        public SettlementBehavior $behavior,
        public ?int $methodId = null,
        public ?int $financialAccountId = null,
        public ?string $accountName = null,
        public ?string $reference = null,
        public ?SettlementPaymentHandler $handler = null,
        public array $line = [],
    ) {}

    /** Abatimento do saldo em aberto na devolução: nenhum dinheiro se move. */
    public static function abatement(Money $amount): self
    {
        return new self($amount, 'Abatimento do saldo', SettlementBehavior::Offset);
    }
}
