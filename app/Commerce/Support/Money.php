<?php

namespace App\Commerce\Support;

use InvalidArgumentException;

/** A non-negative amount in integer minor units of one ISO 4217 currency. Immutable. */
final class Money
{
    private function __construct(public readonly int $minor, public readonly string $currency) {}

    public static function of(int $minor, string $currency): self
    {
        $currency = strtoupper($currency);
        Currencies::exponent($currency);
        if ($minor < 0) {
            throw new InvalidArgumentException('Money is never negative; record refunds and discounts as their own amounts.');
        }

        return new self($minor, $currency);
    }

    public function plus(self $other): self
    {
        return self::of($this->minor + $this->same($other)->minor, $this->currency);
    }

    public function minus(self $other): self
    {
        return self::of($this->minor - $this->same($other)->minor, $this->currency);
    }

    /** A share in basis points (2500 = 25 %), rounded half up to the minor unit. */
    public function basisPoints(int $bp): self
    {
        return self::of(intdiv($this->minor * $bp + 5_000, 10_000), $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->minor === $other->minor;
    }

    /** The amount as a plain decimal string ("125.00"), for display and gateway APIs. */
    public function decimal(): string
    {
        $exponent = Currencies::exponent($this->currency);

        return $exponent === 0 ? (string) $this->minor : number_format($this->minor / 10 ** $exponent, $exponent, '.', '');
    }

    private function same(self $other): self
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException("Cannot mix {$this->currency} and {$other->currency}.");
        }

        return $other;
    }
}
