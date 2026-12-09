<?php

namespace App\Commerce\Support;

/**
 * ISO 4217 currencies Clubarr can price in, with their minor-unit exponent.
 * Gateway support per account is a separate table (C9); this is only the money rule.
 */
final class Currencies
{
    private const EXPONENTS = [
        'AUD' => 2, 'BRL' => 2, 'CAD' => 2, 'CHF' => 2, 'CZK' => 2, 'DKK' => 2, 'EUR' => 2, 'GBP' => 2,
        'HKD' => 2, 'HUF' => 2, 'ILS' => 2, 'JPY' => 0, 'MXN' => 2, 'NOK' => 2, 'NZD' => 2, 'PHP' => 2,
        'PLN' => 2, 'SEK' => 2, 'SGD' => 2, 'THB' => 2, 'USD' => 2,
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::EXPONENTS);
    }

    public static function supported(string $code): bool
    {
        return isset(self::EXPONENTS[strtoupper($code)]);
    }

    public static function exponent(string $code): int
    {
        return self::EXPONENTS[strtoupper($code)] ?? throw new \InvalidArgumentException("Unsupported currency: {$code}");
    }
}
