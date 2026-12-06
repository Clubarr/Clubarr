<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * A last safety net for the logs: whatever ends up in a log line (an
 * exception from an HTTP client, a mail server or a library), these never
 * do: tokens and keys in addresses (?token=…, X-Plex-Token, api_key …),
 * "Bearer …" and "Basic …" credentials, user:password@ in an address, and
 * Clubarr's own API keys (clb_…). Used as a "tap" on every log channel.
 */
final class RedactSecrets
{
    public const REDACTED = '[redacted]';

    private const NAMES = 'x-plex-token|plex-token|access_token|refresh_token|id_token|client_secret|api[_-]?key|apikey|token|password|passwd|secret|signature';

    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            if (method_exists($handler, 'pushProcessor')) {
                $handler->pushProcessor(fn (LogRecord $record) => $record->with(
                    message: self::text($record->message),
                    context: self::clean($record->context),
                    extra: self::clean($record->extra),
                ));
            }
        }
    }

    public static function text(string $text): string
    {
        $patterns = [
            // ?token=…&api_key=… in an address, and token: "…" / password=… in a message
            '/(?<=[?&;\s"\'{,]|^)('.self::NAMES.')("?\s*[=:]\s*"?)([^&\s"\',;}]+)/i' => '$1$2'.self::REDACTED,
            // An OAuth code or state in an address (only as a query parameter: "code" is a common word)
            '/([?&](?:code|state)=)[^&\s"\']+/i' => '$1'.self::REDACTED,
            // Authorization headers
            '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i' => '$1 '.self::REDACTED,
            // https://user:password@host
            '#(\b[a-z][a-z0-9+.-]*://)[^/\s:@]+:[^/\s@]+@#i' => '$1'.self::REDACTED.'@',
            // Clubarr API keys
            '/\bclb_[A-Za-z0-9]{20,}/' => 'clb_'.self::REDACTED,
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private static function clean(array $values, int $depth = 0): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match('/^('.self::NAMES.'|authorization|cookie|key)$/i', $key) === 1 && is_scalar($value) && $value !== '') {
                $values[$key] = self::REDACTED;
            } elseif (is_string($value)) {
                $values[$key] = self::text($value);
            } elseif (is_array($value) && $depth < 5) {
                $values[$key] = self::clean($value, $depth + 1);
            }
        }

        return $values;
    }
}
