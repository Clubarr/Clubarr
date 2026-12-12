<?php

namespace App\Commerce\Tax;

use InvalidArgumentException;

/** Local flat rates only. Missing and ambiguous rates are never guessed. */
final class TaxRates
{
    public static function country(string $country): string
    {
        $country = strtoupper(trim($country));
        if (! preg_match('/^[A-Z]{2}$/D', $country)) {
            throw new InvalidArgumentException('A two-letter billing country is required.');
        }

        return $country;
    }

    public static function date(string $date): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException('A valid tax date is required.');
        }

        return $date;
    }

    public function resolve(string $country, string $date): ?TaxRate
    {
        $country = self::country($country);
        $date = self::date($date);
        $rates = TaxRate::query()->where('country', $country)->whereDate('active_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('active_to')->orWhereDate('active_to', '>', $date))
            ->limit(2)->get();

        if ($rates->count() > 1) {
            throw new InvalidArgumentException('More than one tax rate applies to this country and date.');
        }

        return $rates->first();
    }
}
