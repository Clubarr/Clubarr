<?php

namespace App\Integrations;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Opt-in, shared-cache protection for safe reads. No lock is held during HTTP.
 * Mutations must bypass this protection and are never retried by it.
 */
final class ReadResilience
{
    private const THRESHOLD = 3;

    private const MIN_DELAY = 30;

    private const MAX_DELAY = 300;

    private const STATE_TTL = 900;

    private static function key(string $name, string $base): string
    {
        $parts = parse_url($base) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $path = rtrim($parts['path'] ?? '', '/');

        return 'clubarr:read-resilience:'.hash('sha256', mb_strtolower($name).'|'.$scheme.'://'.$host.':'.$port.$path);
    }

    /** @return array{generation: string, failures: int, until: int, backoff: int} */
    private static function state(string $key): array
    {
        return Cache::get($key, ['generation' => '', 'failures' => 0, 'until' => 0, 'backoff' => 0]);
    }

    /** @return array{key: string, generation: string, probe: bool}|null */
    public static function begin(string $name, string $base): ?array
    {
        try {
            $key = self::key($name, $base);

            return Cache::lock($key.':lock', 10)->block(1, function () use ($key): array {
                $state = self::state($key);
                $now = now()->getTimestamp();
                if ($state['until'] > $now) {
                    throw new IntegrationUnavailable($state['until'] - $now);
                }
                $probe = $state['until'] !== 0;
                if ($probe) {
                    // Lease a single recovery attempt. Its request has no HTTP retries.
                    $state['generation'] = (string) Str::uuid();
                    $state['until'] = $now + max(60, (int) config('clubarr.http_timeout', 15) + 10);
                    Cache::put($key, $state, self::STATE_TTL);
                }

                return ['key' => $key, 'generation' => $state['generation'], 'probe' => $probe];
            });
        } catch (IntegrationUnavailable $error) {
            throw $error;
        } catch (Throwable) {
            // Cache failure must not make an otherwise working integration unavailable.
            return null;
        }
    }

    /** Read-only state; an active lease and a cooldown both prevent new reads.
     *
     * @return array{state: string, retry_after: ?int, failures: ?int}
     */
    public static function diagnostics(string $name, string $base): array
    {
        if (! config('clubarr.integration_resilience', false)) {
            return ['state' => 'disabled', 'retry_after' => null, 'failures' => null];
        }
        try {
            $state = self::state(self::key($name, $base));
            $remaining = max(0, $state['until'] - now()->getTimestamp());

            return [
                'state' => $remaining > 0 ? 'cooldown' : ($state['until'] !== 0 ? 'recovery_due' : 'closed'),
                'retry_after' => $remaining > 0 ? $remaining : null,
                'failures' => $state['failures'],
            ];
        } catch (Throwable) {
            return ['state' => 'unknown', 'retry_after' => null, 'failures' => null];
        }
    }

    /** A bounded provider hint, in seconds; invalid or missing hints are ignored. */
    public static function retryDelay(?string $header): ?int
    {
        if ($header === null || trim($header) === '') {
            return null;
        }
        $header = trim($header);
        if (ctype_digit($header)) {
            return min(self::MAX_DELAY, max(1, (int) $header));
        }
        // Only accept an HTTP-date, not relative expressions such as "tomorrow".
        if (! preg_match('/^[A-Za-z]{3}, \d{2} [A-Za-z]{3} \d{4} \d{2}:\d{2}:\d{2} GMT$/D', $header)) {
            return null;
        }
        $time = strtotime($header);

        return $time === false ? null : min(self::MAX_DELAY, max(1, $time - now()->getTimestamp()));
    }

    /** @param array{key: string, generation: string, probe: bool}|null $permit */
    public static function finish(?array $permit, ?int $status, ?string $retryAfter = null): void
    {
        if ($permit === null) {
            return;
        }
        try {
            $key = $permit['key'];
            Cache::lock($key.':lock', 10)->block(1, function () use ($key, $permit, $status, $retryAfter): void {
                $state = self::state($key);
                if ($state['generation'] !== $permit['generation']) {
                    return; // A late response cannot close or reopen a newer circuit.
                }
                $hint = self::retryDelay($retryAfter);
                $limited = $status === 429 || ($status === 503 && $hint !== null);
                $failed = $status === null || $status === 408 || $limited || ($status >= 500 && $status <= 599);
                if (! $failed) {
                    if ($state['failures'] !== 0 || $permit['probe']) {
                        $state = ['generation' => $permit['probe'] ? (string) Str::uuid() : $state['generation'], 'failures' => 0, 'until' => 0, 'backoff' => 0];
                        Cache::put($key, $state, self::STATE_TTL);
                    }

                    return;
                }
                $state['failures']++;
                if ($limited || $permit['probe'] || $state['failures'] >= self::THRESHOLD) {
                    $delay = $permit['probe'] ? min(self::MAX_DELAY, max(self::MIN_DELAY, $state['backoff'] * 2)) : self::MIN_DELAY;
                    $state['backoff'] = max($delay, $limited ? ($hint ?? self::MIN_DELAY) : 0);
                    $state['until'] = now()->getTimestamp() + $state['backoff'];
                    $state['generation'] = (string) Str::uuid();
                }
                Cache::put($key, $state, self::STATE_TTL);
            });
        } catch (Throwable) {
            // Resilience bookkeeping cannot replace the actual HTTP outcome.
        }
    }
}
