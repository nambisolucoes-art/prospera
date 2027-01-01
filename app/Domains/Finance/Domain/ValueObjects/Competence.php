<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

/** Competência em mês e ano, guardada como AAAAMM. Não existe dia. */
final readonly class Competence
{
    public const RULE = 'regex:/^[0-9]{4}-(0[1-9]|1[0-2])$/D';

    public static function parse(string $value): int
    {
        return (int) str_replace('-', '', $value);
    }

    public static function text(int $value): string
    {
        return substr((string) $value, 0, 4).'-'.substr((string) $value, 4, 2);
    }
}
