<?php

namespace App\Services\Health;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * "Still running" signals: the queue workers (one per set of queues, on
 * every loop), the scheduler (whenever a task starts) and the last
 * successful sync of each media server. A beat is written at most once a
 * minute; a mark (a sync) always.
 */
final class Heartbeats
{
    private const PREFIX = 'clubarr:beat:';

    public static function beat(string $name): void
    {
        try {
            $key = self::PREFIX.$name;
            if ((int) Cache::get($key, 0) <= now()->getTimestamp() - 60) {
                Cache::forever($key, now()->getTimestamp());
            }
        } catch (Throwable) {
            // A missed beat shows as a late one; it never stops the work.
        }
    }

    public static function mark(string $name): void
    {
        try {
            Cache::forever(self::PREFIX.$name, now()->getTimestamp());
        } catch (Throwable) {
        }
    }

    public static function last(string $name): ?int
    {
        $at = Cache::get(self::PREFIX.$name);

        return is_numeric($at) ? (int) $at : null;
    }
}
