<?php

namespace App\Plugins;

use App\Models\Plugin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Where plugins live, recovery mode, and the enabled plugins (read once per request). */
final class Plugins
{
    /** @var Collection<int, Plugin>|null */
    private static $enabled = null;

    public static function path(): string
    {
        return rtrim((string) config('plugins.path'), '/');
    }

    public static function dir(string $id): string
    {
        return self::path().'/'.$id;
    }

    /** @phpstan-impure Recovery flag may change on disk between calls. */
    public static function safeMode(): bool
    {
        return (bool) config('plugins.safe_mode') || is_file(self::path().'/.safe-mode');
    }

    /** @return Collection<int, Plugin> */
    public static function enabled(?string $type = null)
    {
        if (self::$enabled === null) {
            try {
                self::$enabled = Schema::hasTable('plugins') ? Plugin::query()->where('state', Plugin::ENABLED)->orderBy('id')->get()->reject(fn (Plugin $plugin) => PluginManager::retired($plugin->id))->values() : collect();
            } catch (Throwable) {
                self::$enabled = collect(); // no database yet (setup, migrations)
            }
        }

        return $type === null ? self::$enabled : self::$enabled->where('type', $type)->values();
    }

    public static function forget(): void
    {
        self::$enabled = null;
    }
}
