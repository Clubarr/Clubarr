<?php

namespace App\Services;

use App\Models\Plugin;
use App\Models\SiteImage;
use App\Plugins\Manifest;
use App\Plugins\Plugins;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * The look of every page (Site → Look → Theme): "foyer" (Clubarr's own:
 * graphite, a warm projector light, calm tables), "streaming" (dark,
 * posters behind, glass cards), "midnight" (navy cards with bold colours) or "classic" (light or dark). Each has its
 * own stylesheet in public/css/themes and a default accent colour; the
 * admin's accent colour always wins. New installations start on Foyer; older
 * ones keep the theme they had (see the 2026_12_10 migration).
 */
final class Theme
{
    public const THEMES = ['foyer', 'streaming', 'midnight', 'classic'];

    /** @return array<string, string> */
    public static function options(): array
    {
        return [
            'streaming' => __('Streaming'),
            'midnight' => __('Midnight'),
            'classic' => __('Classic'),
            'foyer' => __('Foyer'),
        ];
    }

    public static function current(): string
    {
        // An active theme plugin decides the base theme (Plugins → Themes).
        $plugin = self::plugin();
        if ($plugin !== null && in_array($plugin->manifest['theme']['base'] ?? null, self::THEMES, true)) {
            return $plugin->manifest['theme']['base'];
        }
        $theme = (string) app(SiteSettings::class)->get('theme');

        return in_array($theme, self::THEMES, true) ? $theme : 'foyer';
    }

    /** The accent as #rrggbb, for pages and mails: the admin's, or the theme's own. */
    public static function accentHex(): string
    {
        $hex = (string) app(SiteSettings::class)->get('brand_color');
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return $hex;
        }

        return match (self::current()) {
            'foyer' => '#e8b44c',
            'streaming' => '#e11d48',
            'midnight' => '#f43f5e',
            default => '#7c3aed',
        };
    }

    /** Text on the accent colour (buttons, a mail's top): dark or white, whichever reads better. */
    public static function onAccentHex(?string $accent = null): string
    {
        $hex = ltrim($accent ?? self::accentHex(), '#');
        $channel = function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $l = 0.2126 * $channel(substr($hex, 0, 2)) + 0.7152 * $channel(substr($hex, 2, 2)) + 0.0722 * $channel(substr($hex, 4, 2));
        $dark = 0.0113; // #1a1c22

        return ($l + 0.05) / ($dark + 0.05) > 1.05 / ($l + 0.05) ? '#1a1c22' : '#ffffff';
    }

    /**
     * Colours for public pages (front page, status, unsubscribe).
     *
     * @return array{bg: string, card: string, line: string, text: string, muted: string, radius: string, flat: bool}
     */
    public static function pageColors(): array
    {
        return match (self::current()) {
            'foyer' => ['bg' => '#1a1c22', 'card' => '#23262e', 'line' => '#343844', 'text' => '#ece6da', 'muted' => '#a39e94', 'radius' => '4px', 'flat' => true],
            'midnight' => ['bg' => '#0f172a', 'card' => '#1e293b', 'line' => 'rgba(255,255,255,.08)', 'text' => '#e4e4e7', 'muted' => '#a1a1aa', 'radius' => '10px', 'flat' => false],
            default => ['bg' => '#07070a', 'card' => 'rgba(255,255,255,.04)', 'line' => 'rgba(255,255,255,.08)', 'text' => '#e4e4e7', 'muted' => '#a1a1aa', 'radius' => '999px', 'flat' => false],
        };
    }

    /** Fonts the admin can choose (all on fonts.bunny.net, which the pages may load). */
    public const FONTS = ['Instrument Sans', 'Bricolage Grotesque', 'Inter', 'Outfit', 'Plus Jakarta Sans', 'DM Sans', 'Manrope', 'Poppins', 'Montserrat', 'Nunito', 'Lato', 'Raleway', 'Space Grotesk', 'Merriweather', 'Playfair Display'];

    public static function font(): string
    {
        $own = (string) app(SiteSettings::class)->get('font');
        if (in_array($own, self::FONTS, true)) {
            return $own;
        }

        return match (self::current()) {
            'foyer' => 'Instrument Sans',
            'streaming' => 'Outfit',
            'midnight' => 'Plus Jakarta Sans',
            default => 'Inter',
        };
    }

    /**
     * Foyer's face for headings and big numbers, when the admin has not chosen a font of their own
     * (then that one is used everywhere); null for the other themes.
     */
    public static function displayFont(): ?string
    {
        return self::current() === 'foyer' && ! in_array((string) app(SiteSettings::class)->get('font'), self::FONTS, true)
            ? 'Bricolage Grotesque' : null;
    }

    /**
     * The tokens that depend on settings, for the head of every page: the accent as typed,
     * the text on it, and the display face (with its stylesheet).
     */
    public static function tokens(): HtmlString
    {
        $display = self::displayFont();
        $css = ':root{--cb-accent-hex:'.self::accentHex().';--cb-on-accent:'.self::onAccentHex().($display ? ";--cb-font-display:'".$display."'" : '').'}';

        // Foyer's one moment of motion: decided here, before the page is drawn (no flicker), and played once (public/js/clubarr-motion.js).
        $motion = self::current() === 'foyer' && app(SiteSettings::class)->get('animations') !== '0'
            ? '<script nonce="'.e((string) Vite::cspNonce()).'">try{if(!matchMedia("(prefers-reduced-motion: reduce)").matches){var s=sessionStorage,c=document.documentElement.classList;'
                .'if(!s.getItem("cb-pass"))c.add("cb-enter-pass");if(!s.getItem("cb-ticket:"+location.pathname))c.add("cb-enter-ticket")}}catch(e){}</script>'
                .'<script nonce="'.e((string) Vite::cspNonce()).'" src="'.e(asset('js/clubarr-motion.js')).'?v='.e((string) config('clubarr.version')).'" defer></script>'
            : '';

        return new HtmlString(
            ($display ? '<link rel="stylesheet" href="https://fonts.bunny.net/css?family='.e(strtolower(str_replace(' ', '-', $display))).':600,700,800&display=swap">' : '')
            .'<style id="clubarr-tokens">'.$css.'</style>'.$motion);
    }

    /** Clubarr's base stylesheet (design tokens and shared pieces), for every theme; loaded before the theme's. */
    public static function baseStylesheet(): string
    {
        return asset('css/clubarr.css').'?v='.config('clubarr.version');
    }

    /** The theme's stylesheet, or null (Classic has none). */
    public static function stylesheet(): ?string
    {
        return self::current() === 'classic' ? null : asset('css/themes/'.self::current().'.css').'?v='.config('clubarr.version');
    }

    /**
     * Posters behind sign-in and other simple pages (Streaming only): an
     * invitation page's own, or on the other pages the newest ones when the
     * admin shows posters on the front page. Never titles.
     */
    public static function backdrop(): HtmlString|string
    {
        if (self::current() !== 'streaming') {
            return '';
        }
        $keys = (array) session('join.poster_keys', []);
        if ($keys === [] && app(SiteSettings::class)->get('landing_posters') === '1') {
            try {
                $keys = array_column(app(NewOnServers::class)->forVisitors(18), 'key');
            } catch (Throwable) {
                $keys = [];
            }
        }
        if ($keys === []) {
            return '';
        }
        $images = collect($keys)->take(24)->map(fn ($key) => '<img src="'.e(route('filament.app.join-poster', ['key' => $key])).'" alt="" loading="lazy">')->implode('');

        return new HtmlString('<div class="cb-backdrop" aria-hidden="true">'.str_repeat($images, count($keys) < 12 ? 2 : 1).'</div>');
    }

    /** The active theme plugin (enabled, of type theme), or null for Clubarr's own look. */
    public static function plugin(): ?Plugin
    {
        $id = (string) app(SiteSettings::class)->get('theme_plugin');

        return $id === '' ? null : Plugins::enabled('theme')->firstWhere('id', $id);
    }

    /** CSS variable(s) each theme token sets, on member (mx) and admin (cx) pages. */
    public const PLUGIN_TOKENS = [
        'background' => ['--mx-bg', '--cx-bg'], 'surface' => ['--mx-surface', '--cx-surface'], 'raised' => ['--mx-raised', '--cx-surface-2'],
        'text' => ['--mx-text', '--cx-text'], 'muted' => ['--mx-muted', '--cx-muted'], 'line' => ['--mx-line', '--cx-line'],
        'accent-text' => ['--mx-accent-text', '--cx-accent-text'], 'radius' => ['--mx-radius', '--cx-radius'],
    ];

    public const FONT_STACKS = [
        'system' => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        'serif' => 'ui-serif, Georgia, Cambria, "Times New Roman", serif',
        'rounded' => 'ui-rounded, "SF Pro Rounded", "Nunito", system-ui, sans-serif',
        'mono' => 'ui-monospace, "SF Mono", Menlo, Consolas, monospace',
    ];

    /** A theme plugin's tokens as CSS (values were checked against Manifest::THEME_TOKENS on install, and again here). */
    public static function pluginCss(): HtmlString|string
    {
        $plugin = self::plugin();
        if ($plugin === null) {
            return '';
        }
        $css = '';
        foreach (['light', 'dark'] as $mode) {
            $vars = [];
            foreach ((array) ($plugin->manifest['theme']['tokens'][$mode] ?? []) as $name => $value) {
                if (! Manifest::validToken((string) $name, $value)) {
                    continue;
                }
                if ($name === 'accent' && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) app(SiteSettings::class)->get('brand_color'))) {
                    $vars[] = '--accent:'.$value; // the admin's own accent colour still wins
                    $vars[] = '--on-accent:'.self::onAccentHex($value); // readable text on it, per light and dark
                } elseif ($name === 'font') {
                    $vars[] = '--member-font:'.self::FONT_STACKS[$value];
                    $vars[] = '--cx-font:'.self::FONT_STACKS[$value];
                } else {
                    foreach (self::PLUGIN_TOKENS[$name] ?? [] as $var) {
                        $vars[] = $var.':'.$value;
                    }
                }
            }
            if ($vars !== []) {
                // Both saved mode attributes exist on every page. Only the active shell may choose the palette.
                $css .= 'html:root[data-mx-theme="'.$mode.'"]:has(.mx),html:root[data-cx-theme="'.$mode.'"]:has(.cx){'.implode(';', $vars).'}';
            }
        }

        return $css === '' ? '' : new HtmlString('<style id="clubarr-theme-plugin">'.$css.'</style>');
    }

    /** The admin's own CSS, safe inside a <style> tag (no "<", so it can't end the tag). */
    public static function customCss(): HtmlString|string
    {
        $css = str_replace('<', '', trim((string) app(SiteSettings::class)->get('custom_css')));

        return $css === '' ? '' : new HtmlString('<style id="clubarr-custom-css">'.$css.'</style>');
    }

    /** The app icon's address: the admin's, or Clubarr's own. */
    public static function iconUrl(bool $png = false): string
    {
        $own = SiteImage::urlFor((string) app(SiteSettings::class)->get('app_icon'));

        return $own ?? asset($png ? 'clubarr-icon.png' : 'clubarr-icon.svg');
    }
}
