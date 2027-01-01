<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

use App\Support\Money;

/** Situação da fatura do cartão da empresa. Sempre calculada, nunca gravada. */
enum CardBillStatus: string
{
    case Closed = 'closed';
    case Partial = 'partial';
    case Paid = 'paid';
    case Reopened = 'reopened';

    public static function of(Money $total, Money $paid, bool $reopened): self
    {
        return match (true) {
            $reopened => self::Reopened,
            $paid->cents >= $total->cents => self::Paid,
            $paid->isPositive() => self::Partial,
            default => self::Closed,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Closed => 'Fechada',
            self::Partial => 'Parcialmente paga',
            self::Paid => 'Paga',
            self::Reopened => 'Fechamento desfeito',
        };
    }
}
