<?php

namespace Clubarr\Seasons;

use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin;
use App\Services\SeasonalEffects;
use DateTimeImmutable;
use DateTimeZone;

/** Registers the optional seasonal layer using the visual effects SDK. */
final class SeasonsPlugin extends Plugin
{
    public function register(Extensions $extensions): void
    {
        $extensions->visualEffect('season', function (string $surface): ?array {
            $config = $this->context->record->config ?? [];
            if (($config[$surface] ?? ($surface === 'admin' ? 'no' : 'yes')) !== 'yes') {
                return null;
            }
            $zone = trim((string) ($config['timezone'] ?? '')) ?: (string) config('app.timezone', 'UTC');
            try {
                $timezone = new DateTimeZone($zone);
            } catch (\Exception) {
                $timezone = new DateTimeZone('UTC');
            }
            $preset = SeasonalEffects::preset($config, new DateTimeImmutable('now', $timezone));

            return $preset === null ? null : [
                'preset' => $preset,
                'intensity' => $config['intensity'] ?? 'extreme',
                'density' => $config['density'] ?? 85,
                'speed' => $config['speed'] ?? 65,
                'glow' => $config['glow'] ?? 90,
                'depth' => $config['depth'] ?? 100,
                'decorations' => ($config['decorations'] ?? 'yes') === 'yes',
                'wind' => ($config['wind'] ?? 'yes') === 'yes',
                'palette' => $config['palette'] ?? 'seasonal',
                'colors' => [$config['color_primary'] ?? '', $config['color_secondary'] ?? ''],
            ];
        });
    }
}
