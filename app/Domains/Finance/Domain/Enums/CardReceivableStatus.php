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
    case Reversed = 'reversed';

    public static function of(Money $gross, Money $cleared, bool $reversed): self
    {
        return match (true) {
            $reversed => self::Reversed,
            $cleared->cents >= $gross->cents => self::Cleared,
            ! $cleared->isZero() => self::Partial,
            default => self::Open,
        };
    }
}
