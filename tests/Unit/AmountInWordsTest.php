<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\AmountInWords;
use App\Support\Money;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AmountInWordsTest extends TestCase
{
    #[TestWith(['0.01', 'um centavo'])]
    #[TestWith(['1.00', 'um real'])]
    #[TestWith(['100.00', 'cem reais'])]
    #[TestWith(['170.00', 'cento e setenta reais'])]
    #[TestWith(['1010.21', 'mil e dez reais e vinte e um centavos'])]
    #[TestWith(['2345.00', 'dois mil trezentos e quarenta e cinco reais'])]
    #[TestWith(['101200.00', 'cento e um mil e duzentos reais'])]
    #[TestWith(['1000000.00', 'um milhão de reais'])]
    #[TestWith(['2001001.00', 'dois milhões mil e um reais'])]
    public function test_amounts_are_written_as_people_say_them(string $amount, string $words): void
    {
        $this->assertSame($words, AmountInWords::reais(Money::of($amount)));
    }
}
