<?php

namespace App\Services;

use App\Plugins\PluginBoot;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
use Throwable;

final class VisualEffects
{
    /** @return list<array{key: string, preset: string, intensity: string, density: int, speed: int, glow: int, depth: int, decorations: bool, wind: bool}> */
    public static function forSurface(string $surface): array
    {
        if (! in_array($surface, ['public', 'member', 'admin'], true) || Plugins::safeMode() || ! Theme::motionAllowed()) {
            return [];
        }

        app(PluginBoot::class)->bootAll();
        $enabled = Plugins::enabled('extension')->keyBy('id');
        $effects = [];
        foreach (app(Extensions::class)->visualEffects() as $key => $entry) {
            if (! $enabled->has($entry['plugin'])) {
                continue;
            }
            try {
                $data = ($entry['resolve'])($surface);
                if (! is_array($data) || ! in_array($data['preset'] ?? null, SeasonalEffects::PRESETS, true)) {
                    continue;
                }
                $intensity = $data['intensity'] ?? 'celebration';
                $effects[] = [
                    'key' => $key,
                    'preset' => $data['preset'],
                    'intensity' => in_array($intensity, ['subtle', 'celebration', 'extreme'], true) ? $intensity : 'celebration',
                    'density' => self::bounded($data['density'] ?? 85, 85),
                    'speed' => self::bounded($data['speed'] ?? 65, 65),
                    'glow' => self::bounded($data['glow'] ?? 90, 90, 0),
                    'depth' => self::bounded($data['depth'] ?? 100, 100, 0),
                    'decorations' => ($data['decorations'] ?? true) === true,
                    'wind' => ($data['wind'] ?? true) === true,
                ];
            } catch (Throwable $e) {
                PluginManager::fail($enabled->get($entry['plugin']), $e, 'visual-effects');
            }
        }

        return $effects;
    }

    private static function bounded(mixed $value, int $default, int $min = 10): int
    {
        return is_numeric($value) ? max($min, min(100, (int) $value)) : $default;
    }
}
