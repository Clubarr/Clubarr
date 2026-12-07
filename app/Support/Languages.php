<?php

namespace App\Support;

use App\Plugins\Plugins;
use App\Services\SiteSettings;

/**
 * Which languages Clubarr speaks: English and Danish built in, plus language
 * packs (data-only plugins). The admin chooses which are on, the site's
 * language and the language new members start in (Settings → Languages).
 * At least one language is always on, the site's language among them; a
 * member whose language was turned off gets the site's. Missing lines fall
 * back to English (Laravel's JSON loader returns the English text).
 */
final class Languages
{
    public const CORE = ['en' => 'English', 'da' => 'Dansk'];

    /** @return array<string, array{name: string, source: string}> every usable language, by code */
    public static function installed(): array
    {
        $all = array_map(fn (string $name) => ['name' => $name, 'source' => 'core'], self::CORE);
        foreach (Plugins::enabled('language') as $plugin) {
            $code = (string) ($plugin->manifest['language']['code'] ?? '');
            if ($code !== '' && ! isset(self::CORE[$code])) {
                $all[$code] = ['name' => (string) $plugin->manifest['language']['name'], 'source' => $plugin->id];
            }
        }

        return $all;
    }

    /** @return list<string> codes turned on (never empty, always with the site's language) */
    public static function enabled(): array
    {
        $installed = self::installed();
        $set = app(SiteSettings::class)->get('languages_enabled');
        $codes = $set === null || $set === '' ? array_keys(self::CORE) : array_values(array_intersect(explode(',', $set), array_keys($installed)));
        $site = (string) app(SiteSettings::class)->get('locale');
        if (isset($installed[$site]) && ! in_array($site, $codes, true)) {
            $codes[] = $site;
        }

        return $codes === [] ? ['en'] : $codes;
    }

    /** @return array<string, string> code => name, for the languages that are on */
    public static function options(): array
    {
        $installed = self::installed();

        return array_map(fn (string $code) => $installed[$code]['name'], array_combine(self::enabled(), self::enabled()));
    }

    public static function isEnabled(?string $code): bool
    {
        return is_string($code) && in_array($code, self::enabled(), true);
    }

    /** The site's language (also admin pages and the fallback for members). */
    public static function site(): string
    {
        $site = (string) app(SiteSettings::class)->get('locale');

        return self::isEnabled($site) ? $site : self::enabled()[0];
    }

    /** The language a new member starts in, or null to follow the site's. */
    public static function forNewMembers(): ?string
    {
        $code = (string) app(SiteSettings::class)->get('locale_new_members');

        return self::isEnabled($code) ? $code : null;
    }

    /** @return array<string, string> a language's lines (core file plus any pack), for t() in Vue */
    public static function lines(string $locale): array
    {
        if ($locale === 'en') {
            return [];
        }

        try {
            return app('translator')->getLoader()->load($locale, '*', '*');
        } catch (\Throwable $e) {
            report($e); // a broken file must not take every page down with it

            return [];
        }
    }

    /** Share of Clubarr's texts a language has (English is complete by definition). */
    public static function coverage(string $locale): float
    {
        if ($locale === 'en') {
            return 100.0;
        }
        static $reference = null;
        $reference ??= array_keys(self::lines('da'));
        $have = array_intersect_key(self::lines($locale), array_flip($reference));

        // One decimal: a small pack (a few lines) shows as more than 0 %.
        if ($reference === [] || $have === []) {
            return 0.0;
        }

        return max(0.1, floor(1000 * count($have) / count($reference)) / 10);
    }
}
