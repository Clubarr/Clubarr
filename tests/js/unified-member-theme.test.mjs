import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('landing and Inertia load the same member palette before plugin overrides', () => {
    for (const path of ['resources/views/site/layout.blade.php', 'resources/views/inertia.blade.php']) {
        const original = source(path);
        const fragment = "{{ \\App\\Services\\ThemeSurfaces::fragment('public-head', ['pc' => $pc, 'display' => $display, 'font' => $font, 'color' => $color]) }}";
        const html = path.endsWith('site/layout.blade.php')
            ? original.replace(fragment, source('resources/theme/server/public-head.blade.php')) : original.replace(/\{\{ \\App\\Services\\ThemeSurfaces::fragment\('inertia-head'[^\n]*\}\}/, source('resources/theme/server/inertia-head.blade.php'));
        const shared = html.indexOf('Theme::memberTokensStylesheet()');
        assert.ok(shared >= 0, path + ' must load the shared palette');
        assert.ok(shared < html.indexOf('Theme::pluginCss()'), path + ' must load defaults before overrides');
    }
    const palette = source('public/css/member-tokens.css');
    assert.match(palette, /:root\s*\{[^}]*--mx-bg:\s*#f4f6f8/);
    assert.match(palette, /:root\[data-mx-theme="dark"\]\s*\{[^}]*--mx-bg:\s*#14181d/);
    assert.doesNotMatch(source('resources/theme/member.css'), /--mx-bg:\s*#[0-9a-f]{6}/i);
});

test('public landing derives semantic colors and typography from the member palette', () => {
    const html = source('resources/theme/server/public-head.blade.php');
    for (const [alias, token] of [['bg', 'bg'], ['card', 'surface'], ['raised', 'raised'], ['line', 'line'], ['text', 'text'], ['muted', 'muted'], ['radius', 'radius'], ['accent-text', 'accent-text'], ['ok', 'ok'], ['warn', 'warn'], ['fail', 'fail'], ['site-font', 'font'], ['display', 'display']]) {
        assert.match(html, new RegExp('--' + alias + ':\\s*var\\(--mx-' + token + '\\)'));
    }
});
