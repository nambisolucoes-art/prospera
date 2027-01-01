<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domains\Finance\Domain\ValueObjects\CardSchedule;
use App\Support\Money;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class CardScheduleTest extends TestCase
{
    public function test_fees_are_rounded_once_and_the_fixed_part_enters_once(): void
    {
        $fees = static fn (string $total, int $parts, int $points, string $fixed): ?array => ($rows = CardSchedule::fees(
            Money::of($total)->split($parts),
            $points,
            Money::of($fixed),
        )) === null ? null : array_map(static fn (array $row): string => $row['fee']->decimal(), $rows);

        $this->assertSame(['1.04', '1.04', '1.04', '1.04', '1.04'], $fees('260.00', 5, 200, '0.00'));
        $this->assertSame(['1.54', '1.04', '1.04', '1.04', '1.04'], $fees('260.00', 5, 200, '0.50'));
        $this->assertSame(['1.07', '1.06', '1.06'], $fees('100.00', 3, 319, '0.00'));
        $this->assertNull($fees('0.60', 2, 0, '0.50'));
        $this->assertSame(
            ['2026-11-29', '2026-12-29', '2027-01-29', '2027-02-28'],
            array_map(
                static fn (CarbonImmutable $date): string => $date->toDateString(),
                CardSchedule::dates(CarbonImmutable::parse('2026-11-29'), 'months', 1, 4),
            ),
        );
    }
}
