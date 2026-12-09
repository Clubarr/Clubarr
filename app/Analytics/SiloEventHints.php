<?php

namespace App\Analytics;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** Silo WS events are at-most-once hints; never apply event payloads as state. */
final class SiloEventHints
{
    private bool $hello = false;

    private bool $subscribed = false;

    public function __construct(private int $serverId) {}

    public static function signalKey(int $server): string
    {
        return 'clubarr:activity:silo:'.$server.':last-signal';
    }

    public static function statusKey(int $server): string
    {
        return 'clubarr:activity:silo:'.$server.':status';
    }

    public static function retryKey(int $server): string
    {
        return 'clubarr:activity:silo:'.$server.':retry';
    }

    public function subscribed(): bool
    {
        return $this->subscribed;
    }

    public function message(string $message): bool
    {
        $frame = json_decode($message, true, 32);
        if (! is_array($frame)) {
            throw new RuntimeException('Invalid Silo event frame.');
        }
        $type = $frame['type'] ?? null;
        if ($type === 'access_changed' || $type === 'error') {
            $this->subscribed = false;
            throw new RuntimeException('Silo event authority changed or subscription failed.');
        }
        if ($type === 'hello') {
            if (! is_array($frame['available_channels'] ?? null) || ! in_array('sessions', $frame['available_channels'], true)
                || ($frame['required_action'] ?? null) !== 'none') {
                throw new RuntimeException('Silo did not permit a declared sessions subscription.');
            }
            $this->hello = true;
        } elseif ($type === 'subscribed') {
            if (! $this->hello || ! is_array($frame['channels'] ?? null) || ! in_array('sessions', $frame['channels'], true)) {
                throw new RuntimeException('Silo refused sessions subscription.');
            }
            $this->subscribed = true;
            $this->hint();
        } elseif ($this->subscribed && ($frame['channel'] ?? null) === 'sessions') {
            if ($type === 'snapshot' || ($type === 'event' && in_array($frame['event'] ?? null, ['sessions.replaced', 'session.started', 'session.paused', 'session.resumed', 'session.stopped'], true))) {
                $this->hint();
            }
        }

        return true;
    }

    private function hint(): void
    {
        Cache::add(TracearrEventHints::DIRTY, true, 120);
        if (Cache::add(self::signalKey($this->serverId).':lease', true, 10)) {
            Cache::put(self::signalKey($this->serverId), now()->getTimestamp(), 86400);
        }
    }
}
