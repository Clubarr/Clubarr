<?php

namespace App\Integrations;

use App\Services\SiteSettings;

/** Native notification allowlists; external data is a hint, never a trusted Clubarr action. */
final class InboundWebhook
{
    public const PROVIDERS = ['seerr', 'sonarr', 'radarr'];

    private const SEERR = ['MEDIA_PENDING', 'MEDIA_APPROVED', 'MEDIA_AVAILABLE', 'MEDIA_FAILED', 'MEDIA_DECLINED', 'MEDIA_AUTO_APPROVED', 'MEDIA_AUTO_REQUESTED', 'TEST_NOTIFICATION'];

    private const ARR = ['Grab', 'Download', 'Health', 'HealthRestored', 'Test'];

    public static function secret(string $provider): ?string
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            return null;
        }
        $settings = app(SiteSettings::class);
        $secret = match ($settings->get('inbound_'.$provider.'_mode')) {
            'environment' => config('clubarr.inbound_webhooks.'.$provider),
            'managed' => $settings->get('inbound_'.$provider.'_secret'),
            default => null,
        };

        return is_string($secret) && preg_match('/^[A-Za-z0-9_-]{32,128}$/D', $secret) === 1 ? $secret : null;
    }

    /** @param array<string, mixed> $payload
     * @return array{event: string, title_id: ?int, test: bool}|null
     */
    public static function normalize(string $provider, array $payload): ?array
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            return null;
        }
        $seerr = $provider === 'seerr';
        $event = $payload[$seerr ? 'notification_type' : 'eventType'] ?? null;
        if (! is_string($event) || ! in_array($event, $seerr ? self::SEERR : self::ARR, true)) {
            return null;
        }
        $titleId = null;
        if (! $seerr && $event === 'Download') {
            $title = $payload[$provider === 'sonarr' ? 'series' : 'movie'] ?? null;
            $value = is_array($title) ? ($title[$provider === 'sonarr' ? 'tvdbId' : 'tmdbId'] ?? null) : null;
            if (! is_int($value) || $value < 1 || $value > 2147483647) {
                return null;
            }
            $titleId = $value;
        }

        return ['event' => $event, 'title_id' => $titleId, 'test' => in_array($event, ['Test', 'TEST_NOTIFICATION'], true)];
    }
}
