<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

use App\Support\Money;

/** Situação de um repasse, sempre calculada pelos valores. */
enum CardReceivableStatus: string
{
    case Open = 'open';
    case Partial = 'partial';
    case Cleared = 'cleared';
    case Canceled = 'canceled';
    case Reversed = 'reversed';

    public static function of(Money $gross, Money $cleared, Money $cancelled, bool $reversed): self
    {
        $open = $gross->cents - $cleared->cents - $cancelled->cents;

        return match (true) {
            $reversed => self::Reversed,
            $open === 0 => $cleared->isZero() ? self::Canceled : self::Cleared,
            ! $cleared->isZero() => self::Partial,
            default => self::Open,
        };
    }
}
