<?php

namespace App\Plugins;

use App\Services\Theme;
use App\Services\ThemeContract;

/**
 * A plugin's plugin.json, checked (schema: docs/plugins/manifest.schema.json).
 * Language packs and themes are data only; extensions name a provider class
 * and a PSR-4 namespace inside the plugin's own folder.
 */
final class Manifest
{
    public const TYPES = ['extension', 'theme', 'language'];

    /** What a plugin may ask for; each SDK registration needs its permission. */
    public const PERMISSIONS = [
        'workflow' => 'Add workflow steps',
        'widgets' => 'Add dashboard widgets',
        'navigation' => 'Add navigation items',
        'hooks' => 'React to events in Clubarr',
        'analytics' => 'Add analytics cards',
        'reports' => 'Add report sections',
        'api.routes' => 'Add API endpoints',
        'security' => 'Add access rules, risk signals, enforcement actions and security widgets',
        'database' => 'Create its own database tables',
        'http' => 'Call outside services',
        'integrations' => 'Register external integration adapters',
        'lifecycle' => 'Protect plugin shutdown and retain its data',
        'pages' => 'Register authenticated plugin pages',
        'assets' => 'Serve signed raster images from the plugin',
        'page.actions' => 'Run authenticated plugin page actions',
        'webhooks' => 'Receive verified external webhook events',
        'visual.effects' => 'Register portal visual effects',
    ];

    /** Design tokens a theme may set, and what each value must look like. */
    public const THEME_TOKENS = [
        'accent' => 'color', 'accent-text' => 'color', 'background' => 'color', 'surface' => 'color', 'raised' => 'color',
        'text' => 'color', 'muted' => 'color', 'line' => 'color', 'radius' => 'radius', 'font' => 'font',
        'button-style' => 'button-style', 'button-radius' => 'component-radius', 'button-height' => 'button-height', 'button-padding' => 'button-padding',
        'button-font-size' => 'button-font-size', 'button-weight' => 'button-weight', 'control-radius' => 'radius',
        'card-padding' => 'card-padding', 'navigation-radius' => 'component-radius', 'button-icon-size' => 'button-icon-size',
    ];

    /** V2 themes choose safe built-in effects; no CSS, URLs or scripts in a manifest. */
    public const THEME_EFFECTS = [
        'glow' => ['off', 'soft', 'strong'],
        'glass' => ['off', 'soft'],
        'motion' => ['off', 'subtle', 'atmospheric'],
        'posters' => ['off', 'lift'],
        'hero' => ['classic', 'cinematic'],
        'navigation' => ['classic', 'pill'],
        'layout' => ['standard', 'wide'],
    ];

    public const FONTS = ['system', 'serif', 'rounded', 'mono'];

    public const FIELD_TYPES = ['text', 'textarea', 'number', 'select', 'boolean', 'secret'];

    /** @param array<string, mixed> $data */
    private function __construct(public readonly array $data) {}

    public static function assetName(string $name): bool
    {
        return preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,80}\.(png|jpg|jpeg|webp)$/D', $name) === 1;
    }

    /** @return array<string, string> */
    public function assets(): array
    {
        return $this->data['assets'] ?? [];
    }

    public static function fromFile(string $file): self
    {
        $data = is_file($file) && filesize($file) <= 200_000 ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            throw new InvalidPlugin([__('plugin.json is missing or is not valid JSON.')]);
        }

        return self::fromArray($data);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $errors = [];
        $str = fn (string $key, int $max) => is_string($data[$key] ?? null) && $data[$key] !== '' && mb_strlen($data[$key]) <= $max;
        if (! is_string($data['id'] ?? null) || ! preg_match('#^[a-z0-9][a-z0-9-]{1,40}/[a-z0-9][a-z0-9-]{1,40}$#D', $data['id'])) {
            $errors[] = __('The id must look like vendor/name (lowercase letters, digits, dashes).');
        }
        if (! $str('name', 80)) {
            $errors[] = __('A name is required (at most 80 characters).');
        }
        if (! is_string($data['version'] ?? null) || ! Semver::valid($data['version'])) {
            $errors[] = __('The version must be like 1.2.3.');
        }
        if (! in_array($data['type'] ?? null, self::TYPES, true)) {
            $errors[] = __('The type must be extension, theme or language.');
        }
        if (! is_string($data['clubarr'] ?? null) || ! Semver::validConstraint($data['clubarr'])) {
            $errors[] = __('"clubarr" must say which Clubarr versions it works with, like ">=0.35".');
        }
        if (! in_array((string) ($data['sdk'] ?? ''), (array) config('plugins.supported_sdks', [config('plugins.sdk')]), true)) {
            $errors[] = __('This plugin is for SDK :sdk; Clubarr offers SDK :ours.', ['sdk' => (string) ($data['sdk'] ?? '?'), 'ours' => config('plugins.sdk')]);
        }
        foreach ((array) ($data['requires'] ?? []) as $id => $constraint) {
            if (! is_string($id) || ! preg_match('#^[a-z0-9][a-z0-9-]{1,40}/[a-z0-9][a-z0-9-]{1,40}$#D', $id) || ! is_string($constraint) || ! Semver::validConstraint($constraint)) {
                $errors[] = __('"requires" must map plugin ids to versions.');
            }
        }
        $permissions = (array) ($data['permissions'] ?? []);
        if (array_diff($permissions, array_keys(self::PERMISSIONS)) !== []) {
            $errors[] = __('Unknown permissions: :list.', ['list' => implode(', ', array_diff($permissions, array_keys(self::PERMISSIONS)))]);
        }
        if (array_intersect(['lifecycle', 'pages', 'assets', 'page.actions', 'webhooks', 'visual.effects'], $permissions) !== [] && (($data['type'] ?? null) !== 'extension' || (string) ($data['sdk'] ?? '') !== '2')) {
            $errors[] = __('Lifecycle protection, pages and assets require an SDK 2 extension.');
        }
        if (in_array('webhooks', $permissions, true) && ! in_array('lifecycle', $permissions, true)) {
            $errors[] = __('Webhooks require the lifecycle permission.');
        }
        if (in_array('page.actions', $permissions, true) && ! in_array('pages', $permissions, true)) {
            $errors[] = __('Page actions require the pages permission.');
        }
        $assets = $data['assets'] ?? [];
        if (! is_array($assets) || count($assets) > 100 || ($assets !== [] && ! in_array('assets', $permissions, true))) {
            $errors[] = __('Assets must be declared with the assets permission.');
        } else {
            foreach ($assets as $name => $digest) {
                if (! is_string($name) || ! self::assetName($name) || ! is_string($digest) || ! preg_match('/^[a-f0-9]{64}$/D', $digest)) {
                    $errors[] = __('Assets must map raster image names to SHA-256 digests.');
                    break;
                }
            }
        }
        foreach (['description' => 500, 'author' => 120, 'license' => 40] as $key => $max) {
            if (isset($data[$key]) && ! $str($key, $max)) {
                $errors[] = __(':field is too long.', ['field' => $key]);
            }
        }
        foreach (['homepage', 'repository'] as $key) {
            if (isset($data[$key]) && (! is_string($data[$key]) || ! preg_match('#^https://[^\s]{4,300}$#D', $data[$key]))) {
                $errors[] = __(':field must be an https address.', ['field' => $key]);
            }
        }
        $errors = [...$errors, ...match ($data['type'] ?? null) {
            'extension' => self::checkExtension($data),
            'language' => self::checkLanguage($data),
            'theme' => self::checkTheme($data),
            default => [],
        }, ...self::checkFields((array) ($data['config'] ?? []))];
        if ($errors !== []) {
            throw new InvalidPlugin($errors);
        }

        return new self($data);
    }

    /** @param array<string, mixed> $data @return list<string> */
    private static function checkExtension(array $data): array
    {
        $errors = [];
        if (! is_string($data['provider'] ?? null) || ! preg_match('/^[A-Z][A-Za-z0-9_]*(\\\\[A-Z][A-Za-z0-9_]*)+$/D', $data['provider'])) {
            $errors[] = __('An extension names its provider class, like Vendor\\Plugin\\Provider.');
        }
        $autoload = (array) ($data['autoload'] ?? []);
        if ($autoload === []) {
            $errors[] = __('An extension maps its namespace to a folder in "autoload".');
        }
        foreach ($autoload as $namespace => $dir) {
            if (! is_string($namespace) || ! preg_match('/^[A-Z][A-Za-z0-9_]*(\\\\[A-Z][A-Za-z0-9_]*)*\\\\$/D', $namespace) || str_starts_with($namespace, 'App\\') || str_starts_with($namespace, 'Illuminate\\')
                || ! is_string($dir) || ! self::safePath($dir)) {
                $errors[] = __('"autoload" must map the plugin\'s own namespace (ending in \\) to a folder inside the plugin.');
            }
        }
        if (is_string($data['provider'] ?? null) && ! collect(array_keys($autoload))->contains(fn ($ns) => is_string($ns) && str_starts_with($data['provider'], $ns))) {
            $errors[] = __('The provider class must be inside the plugin\'s namespace.');
        }

        return $errors;
    }

    /** @param array<string, mixed> $data @return list<string> */
    private static function checkLanguage(array $data): array
    {
        $lang = (array) ($data['language'] ?? []);
        $errors = [];
        if (! is_string($lang['code'] ?? null) || ! preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/D', $lang['code']) || in_array($lang['code'], ['en'], true)) {
            $errors[] = __('A language pack needs a language code like "nb" or "pt_BR".');
        }
        if (! is_string($lang['name'] ?? null) || $lang['name'] === '' || mb_strlen($lang['name']) > 40) {
            $errors[] = __('A language pack needs the language\'s own name.');
        }
        if (! is_string($lang['file'] ?? null) || ! self::safePath($lang['file']) || ! str_ends_with($lang['file'], '.json')) {
            $errors[] = __('A language pack names its JSON file, like "lang/nb.json".');
        }
        if (is_string($lang['file'] ?? null) && is_string($lang['code'] ?? null) && basename($lang['file']) !== $lang['code'].'.json') {
            $errors[] = __('The language file must be named after its code, like "lang/:code.json".', ['code' => $lang['code']]);
        }
        if (isset($data['provider']) || isset($data['autoload'])) {
            $errors[] = __('A language pack is data only: no code.');
        }

        return $errors;
    }

    /** Recheck stored theme data before it reaches any surface or preview. */
    public static function usableTheme(mixed $manifest): bool
    {
        return is_array($manifest)
            && ($manifest['type'] ?? null) === 'theme'
            && is_array($manifest['theme'] ?? null)
            && self::checkTheme($manifest) === [];
    }

    /** @param array<string, mixed> $data @return list<string> */
    private static function checkTheme(array $data): array
    {
        $theme = (array) ($data['theme'] ?? []);
        $errors = [];
        if (! in_array($theme['base'] ?? null, Theme::THEMES, true)) {
            $errors[] = __('A theme builds on one of Clubarr\'s themes: :list.', ['list' => implode(', ', Theme::THEMES)]);
        }
        if (array_key_exists('tokens', $theme) && ! is_array($theme['tokens'])) {
            $errors[] = __('Theme tokens are grouped under "light" and "dark".');
        }
        foreach ((array) ($theme['tokens'] ?? []) as $mode => $tokens) {
            if (! in_array($mode, ['light', 'dark'], true) || ! is_array($tokens)) {
                $errors[] = __('Theme tokens are grouped under "light" and "dark".');

                continue;
            }
            foreach ($tokens as $name => $value) {
                if (! self::validToken((string) $name, $value, ThemeContract::version($theme['engine'] ?? null))) {
                    $errors[] = __('Theme token ":name" is not allowed or has a wrong value.', ['name' => (string) $name]);
                }
            }
        }
        $engine = $theme['engine'] ?? 1;
        if (! in_array($engine, [1, 2, ThemeContract::VERSION], true)) {
            $errors[] = __('Unsupported theme engine version.');
        }
        if (array_key_exists('effects', $theme)) {
            if (ThemeContract::version($engine) < 2 || ! is_array($theme['effects'])) {
                $errors[] = __('Theme effects require engine 2 or later and a preset object.');
            } else {
                foreach ($theme['effects'] as $name => $value) {
                    if (! is_string($value) || ! in_array($value, self::THEME_EFFECTS[$name] ?? [], true)) {
                        $errors[] = __('Theme effect ":name" is not allowed.', ['name' => (string) $name]);
                    }
                }
            }
        }
        if (isset($data['provider']) || isset($data['autoload'])) {
            $errors[] = __('A theme is data only: no code.');
        }

        return $errors;
    }

    public static function validToken(string $name, mixed $value, int $engine = 1): bool
    {
        if ($name === 'component-preset') {
            return $engine === ThemeContract::VERSION && ThemeContract::preset($value) !== [];
        }

        if (array_key_exists($name, ThemeContract::componentTokens())) {
            return ThemeContract::validComponentToken($name, $value, $engine);
        }

        return is_string($value) && match (self::THEME_TOKENS[$name] ?? null) {
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/D', $value) === 1,
            'radius' => preg_match('/^\d{1,2}px$/D', $value) === 1,
            'button-style' => in_array($value, ['mixed', 'filled', 'outlined'], true),
            'component-radius' => preg_match('/^(?:\d{1,2}|999)px$/D', $value) === 1,
            'button-height' => self::pixelRange($value, 44, 64),
            'button-padding' => self::pixelRange($value, 8, 32),
            'button-font-size' => self::pixelRange($value, 14, 20),
            'button-weight' => in_array($value, ['400', '500', '600', '700'], true),
            'card-padding' => self::pixelRange($value, 12, 32),
            'button-icon-size' => self::pixelRange($value, 16, 24),
            'font' => in_array($value, self::FONTS, true),
            default => false,
        };
    }

    private static function pixelRange(string $value, int $min, int $max): bool
    {
        return preg_match('/^[1-9]\d?px$/D', $value) === 1 && (int) $value >= $min && (int) $value <= $max;
    }

    /** @param array<mixed> $fields @return list<string> */
    private static function checkFields(array $fields): array
    {
        foreach ($fields as $field) {
            if (! is_array($field) || ! is_string($field['name'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $field['name'])
                || ! is_string($field['label'] ?? null) || ! in_array($field['type'] ?? null, self::FIELD_TYPES, true)) {
                return [__('Each config field needs a name, a label and a type (:types).', ['types' => implode(', ', self::FIELD_TYPES)])];
            }
            $options = $field['options'] ?? null;
            if ($field['type'] === 'select' && (! is_array($options) || $options === [] || array_is_list($options) || array_filter($options, fn ($label) => ! is_string($label)) !== [])) {
                return [__('A select field needs "options": an object of value => label.')];
            }
        }

        return [];
    }

    /** A relative path inside the plugin: no absolute paths, no "..", no backslashes. */
    public static function safePath(string $path): bool
    {
        return $path !== '' && strlen($path) <= 200 && ! str_starts_with($path, '/') && ! str_contains($path, '\\') && ! str_contains($path, "\0")
            && ! in_array('..', explode('/', $path), true) && preg_match('/^[A-Za-z0-9._\/-]+$/D', $path) === 1;
    }

    public function id(): string
    {
        return $this->data['id'];
    }

    public function version(): string
    {
        return $this->data['version'];
    }

    public function type(): string
    {
        return $this->data['type'];
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return array_values((array) ($this->data['permissions'] ?? []));
    }

    /** @return array<string, string> */
    public function requires(): array
    {
        return (array) ($this->data['requires'] ?? []);
    }

    /** Does it fit this Clubarr (a beta counts as its release)? */
    public function compatible(): bool
    {
        return Semver::satisfies(preg_replace('/-.*$/', '', (string) config('clubarr.version')) ?: '0.0.0', $this->data['clubarr']);
    }
}
