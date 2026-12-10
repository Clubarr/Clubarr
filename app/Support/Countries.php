<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Locale;

/** ISO 3166-1 alpha-2 countries with names in the viewer's language (ICU via ext-intl, which the image ships). */
final class Countries
{
    /** ICU region codes that are not countries (EU, UN, eurozone, private use, unknown). */
    private const NOT_COUNTRIES = ['EU', 'EZ', 'UN', 'QO', 'XA', 'XB', 'ZZ'];

    /** @return list<string> */
    public static function codes(): array
    {
        return Cache::rememberForever('clubarr:countries:codes', function (): array {
            $codes = [];
            foreach (range('A', 'Z') as $a) {
                foreach (range('A', 'Z') as $b) {
                    $code = $a.$b;
                    if (! in_array($code, self::NOT_COUNTRIES, true) && Locale::getDisplayRegion('-'.$code, 'en') !== $code) {
                        $codes[] = $code;
                    }
                }
            }

            return $codes;
        });
    }

    public static function valid(string $code): bool
    {
        return in_array(strtoupper($code), self::codes(), true);
    }

    /** @return list<array{code: string, name: string}> */
    public static function options(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $options = array_map(fn (string $c) => ['code' => $c, 'name' => Locale::getDisplayRegion('-'.$c, $locale) ?: $c], self::codes());
        $collator = new \Collator($locale);
        usort($options, fn (array $a, array $b) => $collator->compare($a['name'], $b['name']));

        return $options;
    }
}
