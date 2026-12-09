<?php

namespace App\Commerce\Tax;

use App\Commerce\Catalogue\Price;
use App\Commerce\Support\ExclusiveTaxQuote;
use App\Commerce\Support\Money;
use InvalidArgumentException;

/** Quotes a server-selected catalogue price. Neither a quote nor a zero total authorises fulfilment. */
final readonly class PriceQuote
{
    /**
     * @param  array{mode: string, country: string, rate_id: ?int, rate_bp: ?int, label: ?string, date: string}  $taxSnapshot
     */
    private function __construct(
        public Money $subtotal,
        public Money $discount,
        public ?Money $tax,
        public Money $total,
        public array $taxSnapshot,
    ) {}

    /** Discount must already be authorised and computed on the server. */
    public static function calculate(Price $price, int $quantity, Money $discount, string $country, string $date, TaxRates $rates): self
    {
        $unit = $price->money();
        if ($quantity < 1 || $unit->minor === 0 || $unit->minor > intdiv(PHP_INT_MAX, $quantity)) {
            throw new InvalidArgumentException('Invalid price or quantity.');
        }
        $subtotal = Money::of($unit->minor * $quantity, $unit->currency);
        $discounted = $subtotal->minus($discount);
        $country = TaxRates::country($country);
        $date = TaxRates::date($date);

        $mode = $price->tax_mode;
        if (! in_array($mode, Price::TAX_MODES, true)) {
            throw new InvalidArgumentException('Invalid tax mode.');
        }
        $rate = $mode === 'exclusive' ? $rates->resolve($country, $date) : null;
        $snapshot = ['mode' => $mode, 'country' => $country, 'rate_id' => $rate?->id,
            'rate_bp' => $rate?->rate_bp, 'label' => $rate?->label, 'date' => $date];

        if ($mode === 'exclusive') {
            if ($rate === null) {
                throw new InvalidArgumentException('An exclusive price needs a configured tax rate for the billing country.');
            }
            $quote = ExclusiveTaxQuote::calculate($subtotal, $discount, $rate->rate_bp);

            return new self($subtotal, $discount, $quote->tax, $quote->total, $snapshot);
        }

        // Local rates apply only to exclusive prices. Inclusive prices already
        // include any applicable tax; the actual breakdown is not yet known.
        $tax = $mode === 'none' ? Money::of(0, $unit->currency) : null;

        return new self($subtotal, $discount, $tax, $discounted, $snapshot);
    }
}
