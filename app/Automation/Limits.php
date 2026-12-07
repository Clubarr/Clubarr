<?php

namespace App\Automation;

use App\Services\SiteSettings;

/** The engine's safety limits (settings, with defaults). */
final class Limits
{
    /** Runs started by a run started by a run…: deeper than this is refused. */
    public const MAX_DEPTH = 3;

    /** Attempts of one action before the run fails, unless the node says otherwise. */
    public const ATTEMPTS = 3;

    /** Seconds before the first retry; it doubles each time, up to an hour. */
    public const BACKOFF = 60;

    public static function concurrency(): int
    {
        return max(1, min(20, (int) (app(SiteSettings::class)->get('automation_concurrency') ?: 4)));
    }

    /** A scheduled sweep that would act destructively on more members than this waits for approval. */
    public static function sweep(): int
    {
        return max(1, (int) (app(SiteSettings::class)->get('automation_sweep_limit') ?: 10));
    }

    public static function backoff(int $attempt): int
    {
        return min(3600, self::BACKOFF * 2 ** max(0, $attempt - 1));
    }
}
