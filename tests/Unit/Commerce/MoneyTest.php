<?php

namespace Tests\Unit\Commerce;

use App\Commerce\Support\Currencies;
use App\Commerce\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_amounts_are_integer_minor_units_in_one_currency(): void
    {
        $price = Money::of(12_500, 'dkk');
        $this->assertSame(12_500, $price->minor);
        $this->assertSame('DKK', $price->currency);
        $this->assertSame(13_000, $price->plus(Money::of(500, 'DKK'))->minor);
        $this->assertSame(12_000, $price->minus(Money::of(500, 'DKK'))->minor);
        $this->assertTrue($price->equals(Money::of(12_500, 'DKK')));
    }

    public function test_mixing_currencies_or_unknown_codes_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of(100, 'DKK')->plus(Money::of(100, 'EUR'));
    }

    public function test_unknown_currency_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of(100, 'XYZ');
    }

    public function test_basis_points_round_half_up_and_never_go_negative(): void
    {
        $this->assertSame(2_500, Money::of(10_000, 'DKK')->basisPoints(2_500)->minor); // 25 % tax
        $this->assertSame(1, Money::of(5, 'EUR')->basisPoints(1_000)->minor);           // 0.5 rounds up
        $this->assertSame(0, Money::of(4, 'EUR')->basisPoints(1_000)->minor);
        $this->expectException(InvalidArgumentException::class);
        Money::of(-1, 'EUR');
    }

    public function test_exponents_follow_iso_4217(): void
    {
        $this->assertSame(2, Currencies::exponent('DKK'));
        $this->assertSame(0, Currencies::exponent('JPY'));
        $this->assertSame('125.00', Money::of(12_500, 'DKK')->decimal());
        $this->assertSame('1250', Money::of(1_250, 'JPY')->decimal());
        $this->assertContains('EUR', Currencies::codes());
    }
}
