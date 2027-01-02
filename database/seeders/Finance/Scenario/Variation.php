<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Support\Money;

/** Variação de valores sem sorteio: a mesma chave dá sempre o mesmo número. */
final class Variation
{
    public static function between(string $key, int $minimum, int $maximum): int
    {
        return $minimum + crc32($key) % ($maximum - $minimum + 1);
    }

    public static function money(string $key, int $minimum, int $maximum): Money
    {
        return Money::cents(self::between($key, $minimum * 100, $maximum * 100));
    }

    /** Parte percentual de um valor. */
    public static function share(Money $amount, int $percent): Money
    {
        return $amount->percentage($percent * 100);
    }
}
