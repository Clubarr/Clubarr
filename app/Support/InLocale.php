<?php

namespace App\Support;

use Illuminate\Support\Traits\Localizable;

/** Runs a piece of code in another language and puts the current one back (Laravel's Localizable). */
final class InLocale
{
    use Localizable;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(?string $locale, callable $callback): mixed
    {
        return (new self)->withLocale($locale, $callback);
    }
}
