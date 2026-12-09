<?php

namespace App\Commerce\Support;

use InvalidArgumentException;

/** An exclusive-price quote using an already resolved, explicit tax rate. No gateway or tax policy lookup. */
final readonly class ExclusiveTaxQuote
{
    private function __construct(
        public Money $subtotal,
        public Money $discount,
        public int $rateBp,
        public Money $tax,
        public Money $total,
    ) {}

    public static function calculate(Money $subtotal, Money $discount, int $rateBp): self
    {
        if ($rateBp < 0) {
            throw new InvalidArgumentException('Tax rate cannot be negative.');
        }

        $net = $subtotal->minus($discount);
        // Split the rate and amount so intermediate products stay in integer range.
        // Round the remaining fraction half up to one minor unit.
        $fraction = $rateBp % 10_000;
        $wholeTax = self::multiply($net->minor, intdiv($rateBp, 10_000));
        $fractionTax = intdiv($net->minor, 10_000) * $fraction;
        $remainderTax = intdiv(($net->minor % 10_000) * $fraction + 5_000, 10_000);
        $tax = self::add(self::add($wholeTax, $fractionTax), $remainderTax);
        $total = self::add($net->minor, $tax);

        return new self($subtotal, $discount, $rateBp, Money::of($tax, $net->currency), Money::of($total, $net->currency));
    }

    private static function multiply(int $left, int $right): int
    {
        if ($left !== 0 && $right > intdiv(PHP_INT_MAX, $left)) {
            throw new InvalidArgumentException('Tax amount exceeds the supported integer range.');
        }

        return $left * $right;
    }

    private static function add(int $left, int $right): int
    {
        if ($right > PHP_INT_MAX - $left) {
            throw new InvalidArgumentException('Quote exceeds the supported integer range.');
        }

        return $left + $right;
    }
}
