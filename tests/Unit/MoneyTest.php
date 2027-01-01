<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_allocation_always_closes_and_gives_extra_cents_to_the_first_lines(): void
    {
        $this->assertSame(['33.34', '33.33', '33.33'], $this->decimals(Money::of('100.00')->split(3)));
        $this->assertSame(['420.00', '280.00'], $this->decimals(Money::of('700.00')->allocate([6000, 4000])));
        $this->assertSame(['-0.34', '-0.33', '-0.33'], $this->decimals(Money::of('-1.00')->split(3)));

        foreach ([1, 2, 99, 101, 10_001, 99_999_999_999_999] as $cents) {
            foreach ([1, 2, 3, 7, 120] as $parts) {
                $this->assertSame($cents, Money::sum(Money::cents($cents)->split($parts))->cents);
            }
        }
    }

    public function test_products_and_percentages_round_once(): void
    {
        $this->assertSame('3.34', Money::product('1.3333', '2.5050')->decimal());
        $this->assertSame('0.01', Money::product('0.5', '0.01')->decimal());
        $this->assertSame('5.20', Money::of('260')->percentage(200)->decimal());
        $this->assertSame('3.19', Money::of('100')->percentage(319)->decimal());
        $this->assertSame('-R$ 1.234,05', Money::of('-1234.05')->formatted());
    }

    /**
     * @param  array<array-key, Money>  $amounts
     * @return array<array-key, string>
     */
    private function decimals(array $amounts): array
    {
        return array_map(static fn (Money $amount): string => $amount->decimal(), $amounts);
    }
}
