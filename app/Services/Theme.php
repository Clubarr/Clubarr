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

    public static function current(?string $scope = null): string
    {
        // An active theme plugin decides the base theme (Plugins → Themes).
        $plugin = self::plugin($scope);
        if ($plugin !== null && in_array($plugin->manifest['theme']['base'] ?? null, self::THEMES, true)) {
            return $plugin->manifest['theme']['base'];
        }
        $theme = (string) app(SiteSettings::class)->get('theme');

        return in_array($theme, self::THEMES, true) ? $theme : 'foyer';
    }

    /** The accent as #rrggbb, for pages and mails: the admin's, or the theme's own. */
    public static function accentHex(?string $scope = null): string
    {
        $hex = (string) app(SiteSettings::class)->get('brand_color');
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return $hex;
        }

        return match (self::current($scope)) {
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
    public static function pageColors(?string $scope = null): array
    {
        return match (self::current($scope)) {
            'foyer' => ['bg' => '#1a1c22', 'card' => '#23262e', 'line' => '#343844', 'text' => '#ece6da', 'muted' => '#a39e94', 'radius' => '4px', 'flat' => true],
            'midnight' => ['bg' => '#0f172a', 'card' => '#1e293b', 'line' => 'rgba(255,255,255,.08)', 'text' => '#e4e4e7', 'muted' => '#a1a1aa', 'radius' => '10px', 'flat' => false],
            default => ['bg' => '#07070a', 'card' => 'rgba(255,255,255,.04)', 'line' => 'rgba(255,255,255,.08)', 'text' => '#e4e4e7', 'muted' => '#a1a1aa', 'radius' => '999px', 'flat' => false],
        };
    }

    /** Fonts the admin can choose (all on fonts.bunny.net, which the pages may load). */
    public const FONTS = ['Instrument Sans', 'Bricolage Grotesque', 'Inter', 'Outfit', 'Plus Jakarta Sans', 'DM Sans', 'Manrope', 'Poppins', 'Montserrat', 'Nunito', 'Lato', 'Raleway', 'Space Grotesk', 'Merriweather', 'Playfair Display'];

    public static function font(?string $scope = null): string
    {
        $own = (string) app(SiteSettings::class)->get('font');
        if (in_array($own, self::FONTS, true)) {
            return $own;
        }

        return match (self::current($scope)) {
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
    public static function displayFont(?string $scope = null): ?string
    {
        return self::current($scope) === 'foyer' && ! in_array((string) app(SiteSettings::class)->get('font'), self::FONTS, true)
            ? 'Bricolage Grotesque' : null;
    }

    /**
     * The tokens that depend on settings, for the head of every page: the accent as typed,
     * the text on it, and the display face (with its stylesheet).
     */
    public static function tokens(?string $scope = null): HtmlString
    {
        $display = self::displayFont($scope);
        $accent = self::accentHex($scope);
        $css = ':root{--cb-accent-hex:'.$accent.';--cb-on-accent:'.self::onAccentHex($accent).($display ? ";--cb-font-display:'".$display."'" : '').'}';

        // Foyer's one moment of motion: decided here, before the page is drawn (no flicker), and played once (public/js/clubarr-motion.js).
        $motion = self::current($scope) === 'foyer' && self::motionAllowed()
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

    /** Canonical light and dark member/public defaults, before plugin overrides. */
    public static function memberTokensStylesheet(): string
    {
        return asset('css/member-tokens.css').'?v='.config('clubarr.version');
    }

    /** The theme's stylesheet, or null (Classic has none). */
    public static function stylesheet(?string $scope = null): ?string
    {
        return self::current($scope) === 'classic' ? null : asset('css/themes/'.self::current($scope).'.css').'?v='.config('clubarr.version');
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

    public const SCOPES = ['admin', 'member', 'public'];

    /** The saved selection (inherit, built-in default, or enabled theme id). */
    public static function selection(string $scope): string
    {
        return in_array($scope, self::SCOPES, true)
            ? (string) app(SiteSettings::class)->get('theme_'.$scope.'_plugin', 'inherit')
            : 'inherit';
    }

    /** Legacy installs inherit the original shared theme; public inherits member. */
    public static function plugin(?string $scope = null): ?Plugin
    {
        if (Plugins::safeMode()) {
            return null;
        }
        $id = $scope === null ? 'inherit' : self::selection($scope);
        if ($id === 'inherit') {
            if ($scope === 'public') {
                return self::plugin('member');
            }
            $id = (string) app(SiteSettings::class)->get('theme_plugin');
        }

        $plugin = $id === '' || $id === 'default' ? null : Plugins::enabled('theme')->firstWhere('id', $id);

        return $plugin && Manifest::usableTheme($plugin->manifest) ? $plugin : null;
    }

    public static function engine(string $scope): int
    {
        return ThemeContract::version(self::plugin($scope)?->manifest['theme']['engine'] ?? null);
    }

    /**
     * Data-only preview: discard everything except the same allowlisted theme presets.
     *
     * @return array<string, mixed>|null
     */
    public static function preview(mixed $manifest): ?array
    {
        if (! Manifest::usableTheme($manifest)) {
            return null;
        }
        $theme = $manifest['theme'];
        $engine = ThemeContract::version($theme['engine'] ?? null);
        $tokens = [];
        foreach (['light', 'dark'] as $mode) {
            $tokens[$mode] = array_filter((array) ($theme['tokens'][$mode] ?? []), fn ($value, $name) => Manifest::validToken((string) $name, $value, $engine), ARRAY_FILTER_USE_BOTH);
        }
        $effects = $engine >= 2 ? array_filter((array) ($theme['effects'] ?? []), fn ($value, $name) => is_string($value) && in_array($value, Manifest::THEME_EFFECTS[$name] ?? [], true), ARRAY_FILTER_USE_BOTH) : [];

        return ['engine' => $engine, 'base' => in_array($theme['base'] ?? null, self::THEMES, true) ? $theme['base'] : 'classic', 'tokens' => $tokens, 'effects' => $effects];
    }

    /** @return array<string, mixed> */
    public static function previewSettings(): array
    {
        $settings = app(SiteSettings::class);
        $accent = (string) $settings->get('brand_color');

        return [
            'selections' => collect(self::SCOPES)->mapWithKeys(fn (string $scope) => [$scope => self::selection($scope)])->all(),
            'active' => collect(self::SCOPES)->mapWithKeys(fn (string $scope) => [$scope => self::plugin($scope)?->id])->all(),
            'effects' => collect(['glow', 'glass', 'motion', 'posters'])->mapWithKeys(fn (string $name) => [$name => $settings->get('theme_'.$name) !== '0'])->all(),
            'intensity' => self::motionIntensity(),
            'buttonStyles' => ['member' => self::buttonStyleOverride('member'), 'public' => self::buttonStyleOverride('public')],
            'animations' => $settings->get('animations') !== '0',
            'brandAccent' => preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? $accent : null,
            'safeMode' => Plugins::safeMode(),
        ];
    }

    public const BUTTON_STYLES = ['mixed', 'filled', 'outlined'];

    public static function buttonStyleOverride(string $scope): string
    {
        if (! in_array($scope, ['member', 'public'], true) || Plugins::safeMode()) {
            return 'inherit';
        }
        $value = (string) app(SiteSettings::class)->get('theme_'.$scope.'_button_style');

        return in_array($value, self::BUTTON_STYLES, true) ? $value : 'inherit';
    }

    public static function buttonStyle(string $scope, string $mode): string
    {
        if (Plugins::safeMode() || ($scope === 'admin' && self::engine($scope) !== ThemeContract::VERSION)) {
            return 'mixed';
        }
        $override = self::buttonStyleOverride($scope);
        if ($override !== 'inherit') {
            return $override;
        }
        if ($scope === 'public' && self::selection('public') === 'inherit') {
            return self::buttonStyle('member', $mode);
        }
        $value = self::plugin($scope)?->manifest['theme']['tokens'][$mode]['button-style'] ?? null;

        if (is_string($value) && in_array($value, self::BUTTON_STYLES, true)) {
            return $value;
        }

        return $scope !== 'admin' && self::plugin($scope) === null ? 'outlined' : 'mixed';
    }

    /** @return list<string> */
    private static function buttonStyleVars(string $style): array
    {
        if ($style === 'mixed') {
            return [];
        }
        $fill = $style === 'filled' ? 'var(--mx-accent)' : 'transparent';
        $text = $style === 'filled' ? 'var(--mx-on-accent)' : 'var(--mx-accent-text)';
        $border = $style === 'filled' ? 'transparent' : 'var(--mx-accent-text)';
        $vars = [];
        foreach (['primary', 'secondary', 'quiet'] as $variant) {
            $vars[] = '--mx-button-'.$variant.'-bg:'.$fill;
            $vars[] = '--mx-button-'.$variant.'-text:'.$text;
            $vars[] = '--mx-button-'.$variant.'-border:'.$border;
            $vars[] = '--mx-button-'.$variant.'-hover-border:'.$border;
        }
        $vars[] = '--mx-button-quiet-padding:var(--mx-button-padding)';
        $vars[] = '--mx-button-quiet-hover-bg:'.$fill;
        $vars[] = '--mx-ticket-button-bg:'.$fill;
        $vars[] = '--mx-ticket-button-text:'.$text;
        $vars[] = '--mx-ticket-button-border:'.$border;
        // An accent-filled ticket needs an inverse action surface to remain distinguishable.
        $vars[] = '--mx-ticket-accent-button-bg:'.($style === 'filled' ? 'var(--mx-on-accent)' : 'transparent');
        $vars[] = '--mx-ticket-accent-button-text:'.($style === 'filled' ? 'var(--mx-accent)' : 'var(--mx-on-accent)');
        $vars[] = '--mx-ticket-accent-button-border:var(--mx-on-accent)';

        return $vars;
    }

    public const MOTION_INTENSITIES = ['subtle', 'balanced', 'immersive'];

    public static function motionAllowed(): bool
    {
        $settings = app(SiteSettings::class);

        return $settings->get('animations') !== '0' && $settings->get('theme_motion') !== '0';
    }

    public static function motionIntensity(): string
    {
        $value = (string) app(SiteSettings::class)->get('theme_motion_intensity');

        return in_array($value, self::MOTION_INTENSITIES, true) ? $value : 'balanced';
    }

    private static function atmosphereFor(?Plugin $plugin): ?string
    {
        $theme = $plugin?->manifest['theme'] ?? [];

        return ThemeContract::version($theme['engine'] ?? null) >= 2 && ($theme['effects']['motion'] ?? null) === 'atmospheric' && self::motionAllowed()
            ? self::motionIntensity() : null;
    }

    public static function atmosphere(string $scope): ?string
    {
        return $scope === 'admin' ? null : self::atmosphereFor(self::plugin($scope));
    }

    /** CSS variable(s) each theme token sets, on member (mx) and admin (cx) pages. */
    public const PLUGIN_TOKENS = [
        'background' => ['--mx-bg', '--cx-bg'], 'surface' => ['--mx-surface', '--cx-surface'], 'raised' => ['--mx-raised', '--cx-surface-2'],
        'text' => ['--mx-text', '--cx-text'], 'muted' => ['--mx-muted', '--cx-muted'], 'line' => ['--mx-line', '--cx-line'],
        'accent-text' => ['--mx-accent-text', '--cx-accent-text'], 'radius' => ['--mx-radius', '--cx-radius'],
        'button-radius' => ['--mx-button-radius'], 'button-height' => ['--mx-button-height'], 'button-padding' => ['--mx-button-padding'],
        'button-font-size' => ['--mx-button-font-size'], 'button-weight' => ['--mx-button-weight'], 'control-radius' => ['--mx-control-radius'],
        'card-padding' => ['--mx-card-padding'], 'navigation-radius' => ['--mx-navigation-radius'], 'button-icon-size' => ['--mx-button-icon-size'],
    ];

    public const FONT_STACKS = [
        'system' => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        'serif' => 'ui-serif, Georgia, Cambria, "Times New Roman", serif',
        'rounded' => 'ui-rounded, "SF Pro Rounded", "Nunito", system-ui, sans-serif',
        'mono' => 'ui-monospace, "SF Mono", Menlo, Consolas, monospace',
    ];

    /**
     * V2 effects are fixed presets, not plugin-provided CSS. Admin layout is unchanged.
     *
     * @return list<string>
     */
    private static function effectVars(Plugin $plugin): array
    {
        $theme = $plugin->manifest['theme'] ?? [];
        if (ThemeContract::version($theme['engine'] ?? null) < 2) {
            return [];
        }
        $settings = app(SiteSettings::class);
        $effects = (array) ($theme['effects'] ?? []);
        $vars = [];
        foreach ($effects as $name => $value) {
            if (! is_string($value) || ! in_array($value, Manifest::THEME_EFFECTS[$name] ?? [], true)) {
                continue;
            }
            if (in_array($name, ['glow', 'glass', 'motion', 'posters'], true) && $settings->get('theme_'.$name) === '0') {
                continue;
            }
            if (in_array($name, ['motion', 'posters'], true) && ! self::motionAllowed()) {
                continue;
            }
            $preset = match ($name) {
                'glow' => match ($value) {
                    'soft' => ['--mx-theme-glow:18%'],
                    'strong' => ['--mx-theme-glow:30%'],
                    default => [],
                },
                'glass' => $value === 'soft' ? ['--mx-theme-glass:12px', '--mx-theme-glass-filter:blur(12px)', '--mx-theme-opacity:88%'] : [],
                'motion' => match ($value) {
                    'subtle' => ['--mx-theme-motion:mx-theme-enter', '--mx-theme-duration:240ms'],
                    'atmospheric' => ['--mx-theme-motion:mx-theme-enter', '--mx-theme-duration:420ms'],
                    default => [],
                },
                'posters' => $value === 'lift' ? ['--mx-theme-lift:-4px', '--mx-theme-poster-scale:1.04'] : [],
                'hero' => $value === 'cinematic' ? ['--mx-theme-hero:24%', '--mx-theme-hero-padding:1.5rem'] : [],
                'navigation' => $value === 'pill' ? ['--mx-theme-nav:999px', '--mx-theme-nav-glow:22%'] : [],
                'layout' => $value === 'wide' ? ['--mx-max:90rem', '--mx-poster:11rem'] : [],
                default => [],
            };
            $vars = [...$vars, ...$preset];
        }

        if (self::atmosphereFor($plugin) !== null && $settings->get('theme_glow') !== '0' && in_array($effects['glow'] ?? null, ['soft', 'strong'], true)) {
            $vars[] = '--mx-atmosphere-drift:mx-atmosphere-drift';
            $vars[] = '--mx-atmosphere-shine:mx-atmosphere-shine';
        }

        return $vars;
    }

    /** Root selectors follow the currently rendered shell, including Inertia navigation. */
    public static function pluginCss(): HtmlString|string
    {
        if (Plugins::safeMode()) {
            return '';
        }

        $css = '';
        $customAccent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) app(SiteSettings::class)->get('brand_color'));
        foreach (self::SCOPES as $scope) {
            $plugin = self::plugin($scope);
            $engine = ThemeContract::version($plugin?->manifest['theme']['engine'] ?? null);
            // No overrides are needed on an unchanged, plugin-free installation.
            if ($plugin === null && self::plugin() === null && self::selection($scope) === 'inherit'
                && ($scope === 'admin' || (self::buttonStyle($scope, 'light') === 'mixed' && self::buttonStyle($scope, 'dark') === 'mixed'))) {
                continue;
            }
            $shell = match ($scope) {
                'admin' => ':has(.cx)',
                'member' => ':has(.mx):not(:has(.mx-public, .site-public))',
                default => ':has(.mx-public, .site-public)',
            };
            $prefix = $scope === 'admin' ? 'cx' : 'mx';
            foreach (['light', 'dark'] as $mode) {
                $vars = [];
                $accent = self::accentHex($scope);
                $tokens = (array) ($plugin?->manifest['theme']['tokens'][$mode] ?? []);
                foreach (ThemeContract::components($tokens, $engine) as $key => $setting) {
                    $vars[] = '--v3-'.$key.':'.$setting;
                }
                foreach ($tokens as $name => $value) {
                    if (! Manifest::validToken((string) $name, $value, $engine)) {
                        continue;
                    }
                    if ($scope === 'admin' && $engine === ThemeContract::VERSION && in_array($name, ThemeContract::ACTION_GEOMETRY, true)) {
                        $vars[] = '--cx-'.$name.':'.$value;
                    } elseif ($name === 'accent' && ! $customAccent) {
                        $accent = $value;
                    } elseif ($name === 'font') {
                        $vars[] = ($scope === 'admin' ? '--cx-font:' : '--member-font:').self::FONT_STACKS[$value];
                    } else {
                        foreach (self::PLUGIN_TOKENS[$name] ?? [] as $var) {
                            if (str_starts_with($var, '--'.$prefix.'-')) {
                                $vars[] = $var.':'.$value;
                            }
                        }
                    }
                }
                $vars[] = '--accent:'.$accent;
                $vars[] = '--on-accent:'.self::onAccentHex($accent);
                if ($plugin !== null && $scope !== 'admin') {
                    $vars = [...$vars, ...self::effectVars($plugin)];
                }
                if ($scope !== 'admin') {
                    $vars = [...$vars, ...self::buttonStyleVars(self::buttonStyle($scope, $mode))];
                } elseif ($engine === ThemeContract::VERSION) {
                    $vars = [...$vars, ...ThemeContract::adminActions(self::buttonStyle($scope, $mode), $accent, self::onAccentHex($accent))];
                }
                $css .= 'html:root[data-'.$prefix.'-theme="'.$mode.'"]'.$shell.'{'.implode(';', $vars).'}';
            }
        }

        return $css === '' ? '' : new HtmlString('<style id="clubarr-theme-plugin">'.$css.'</style>');
    }

    /** The admin's own CSS, safe inside a <style> tag (no "<", so it can't end the tag). */
    public static function customCss(): HtmlString|string
    {
        if (Plugins::safeMode()) {
            return '';
        }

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
