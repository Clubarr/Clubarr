<?php

namespace Tests\Unit\Commerce;

use App\Commerce\Support\ExclusiveTaxQuote;
use App\Commerce\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ExclusiveTaxQuoteTest extends TestCase
{
    public function test_tax_is_calculated_on_the_discounted_exclusive_subtotal(): void
    {
        $quote = $this->quote(10_000, 2_000, 2_500);

        $this->assertSame(10_000, $quote->subtotal->minor);
        $this->assertSame(2_000, $quote->discount->minor);
        $this->assertSame(2_000, $quote->tax->minor);
        $this->assertSame(10_000, $quote->total->minor);
        $this->assertSame('DKK', $quote->total->currency);
        $this->assertSame(2_500, $quote->rateBp);
    }

    public function test_tax_rounds_half_up_in_minor_units_even_for_zero_decimal_currencies(): void
    {
        $this->assertSame(1, $this->quote(5, 0, 1_000, 'JPY')->tax->minor);
        $this->assertSame(0, $this->quote(4, 0, 1_000, 'JPY')->tax->minor);
    }

    public function test_zero_totals_and_an_explicit_zero_rate(): void
    {
        $this->assertSame(0, $this->quote(10_000, 10_000, 2_500)->total->minor);
        $this->assertSame(10_000, $this->quote(10_000, 0, 0)->total->minor);
    }

    public function test_negative_rates_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->quote(100, 0, -1);
    }

    public function test_discounts_cannot_exceed_the_subtotal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->quote(100, 101, 2_500);
    }

    public function test_mixed_currencies_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ExclusiveTaxQuote::calculate(Money::of(100, 'DKK'), Money::of(10, 'EUR'), 2_500);
    }

    public function test_total_overflow_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->quote(PHP_INT_MAX, 0, 1);
    }

    public function test_tax_overflow_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->quote(10_000, 0, PHP_INT_MAX);
    }

    public function test_large_representable_amounts_are_exact_without_intermediate_overflow(): void
    {
        $quote = $this->quote(4_000_000_000_000_000_000, 0, 2_500);

        $this->assertSame(1_000_000_000_000_000_000, $quote->tax->minor);
        $this->assertSame(5_000_000_000_000_000_000, $quote->total->minor);
    }

    public function test_rates_above_one_hundred_percent_are_not_silently_truncated(): void
    {
        $this->assertSame(12_500, $this->quote(5_000, 0, 15_000)->total->minor);
    }

    private function quote(int $subtotal, int $discount, int $rateBp, string $currency = 'DKK'): ExclusiveTaxQuote
    {
        return ExclusiveTaxQuote::calculate(Money::of($subtotal, $currency), Money::of($discount, $currency), $rateBp);
    }
}
