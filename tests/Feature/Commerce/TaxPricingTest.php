<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Support\Money;
use App\Commerce\Tax\PriceQuote;
use App\Commerce\Tax\TaxRate;
use App\Commerce\Tax\TaxRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class TaxPricingTest extends TestCase
{
    use RefreshDatabase;

    private function rate(array $attributes = []): TaxRate
    {
        return TaxRate::query()->create($attributes + [
            'country' => 'DK', 'rate_bp' => 2500, 'label' => 'Test rate',
            'active_from' => '2026-01-01', 'active_to' => null,
        ]);
    }

    private function price(string $mode, int $minor = 10_000): Price
    {
        return new Price(['tax_mode' => $mode, 'amount_minor' => $minor, 'currency' => 'DKK']);
    }

    public function test_rates_are_country_specific_and_effective_on_half_open_dates(): void
    {
        $old = $this->rate(['active_to' => '2026-07-01']);
        $new = $this->rate(['active_from' => '2026-07-01', 'rate_bp' => 2000]);
        $this->rate(['country' => 'SE']);

        $rates = app(TaxRates::class);
        $this->assertSame($old->id, $rates->resolve('dk', '2026-06-30')->id);
        $this->assertSame($new->id, $rates->resolve('DK', '2026-07-01')->id);
        $this->assertNull($rates->resolve('DK', '2025-12-31'));
        $this->assertNull($rates->resolve('DE', '2026-07-01'));
    }

    public function test_overlapping_rates_fail_closed(): void
    {
        $this->rate();
        $this->rate(['active_from' => '2026-03-01']);
        $this->expectException(InvalidArgumentException::class);
        app(TaxRates::class)->resolve('DK', '2026-04-01');
    }

    public function test_exclusive_quote_uses_a_trusted_rate_after_discount_and_snapshots_it(): void
    {
        $rate = $this->rate();
        $quote = PriceQuote::calculate($this->price('exclusive'), 2, Money::of(2000, 'DKK'), 'DK', '2026-02-01', app(TaxRates::class));

        $this->assertSame(20_000, $quote->subtotal->minor);
        $this->assertSame(2000, $quote->discount->minor);
        $this->assertSame(4500, $quote->tax?->minor);
        $this->assertSame(22_500, $quote->total->minor);
        $this->assertSame(['mode' => 'exclusive', 'country' => 'DK', 'rate_id' => $rate->id,
            'rate_bp' => 2500, 'label' => 'Test rate', 'date' => '2026-02-01'], $quote->taxSnapshot);
    }

    public function test_exclusive_price_without_a_rate_is_refused_even_on_zero_total(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceQuote::calculate($this->price('exclusive'), 1, Money::of(10_000, 'DKK'), 'DK', '2026-02-01', app(TaxRates::class));
    }

    public function test_inclusive_price_is_not_increased_or_claimed_to_be_tax_free(): void
    {
        $this->rate();
        $quote = PriceQuote::calculate($this->price('inclusive'), 1, Money::of(1000, 'DKK'), 'DK', '2026-02-01', app(TaxRates::class));
        $this->assertSame(9000, $quote->total->minor);
        $this->assertNull($quote->tax);
        $this->assertSame('inclusive', $quote->taxSnapshot['mode']);
        $this->assertNull($quote->taxSnapshot['rate_bp']);
    }

    public function test_no_tax_price_has_an_explicit_zero_tax_amount(): void
    {
        $quote = PriceQuote::calculate($this->price('none'), 1, Money::of(1000, 'DKK'), 'DK', '2026-02-01', app(TaxRates::class));
        $this->assertSame(9000, $quote->total->minor);
        $this->assertSame(0, $quote->tax?->minor);
    }

    public function test_quantity_must_be_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceQuote::calculate($this->price('none'), 0, Money::of(0, 'DKK'), 'DK', '2026-02-01', app(TaxRates::class));
    }

    public function test_quantity_cannot_overflow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceQuote::calculate($this->price('none', PHP_INT_MAX), 2, Money::of(0, 'DKK'), 'DK', '2026-02-01', app(TaxRates::class));
    }

    public function test_wrong_currency_is_refused_even_without_tax(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceQuote::calculate($this->price('none'), 1, Money::of(0, 'EUR'), 'DK', '2026-02-01', app(TaxRates::class));
    }

    public function test_discount_cannot_exceed_subtotal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceQuote::calculate($this->price('inclusive'), 1, Money::of(10_001, 'DKK'), 'DK', '2026-02-01', app(TaxRates::class));
    }
}
