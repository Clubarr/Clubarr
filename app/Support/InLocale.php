<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Traits\Localizable;

/** Runs a piece of code in another language and puts the current one back (Laravel's Localizable). */
final class InLocale
{
    use Localizable;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(?string $locale, Closure $callback): mixed
    {
        return (new self)->withLocale($locale, $callback);
    }
}
