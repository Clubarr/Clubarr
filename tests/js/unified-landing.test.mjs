import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('landing uses the common portal chrome and member-style controls', () => {
    const view = source('resources/views/site/layout.blade.php');
    const head = source('resources/theme/server/public-head.blade.php');
    assert.match(view, /ThemeSurfaces::fragment\('public-head'/);
    assert.match(view, /class="portal-header"/);
    assert.match(view, /class="top portal-header-inner"/);
    assert.match(view, /class="brand portal-brand"/);
    assert.match(view, /class="site-mark portal-brand-mark"/);
    assert.match(view, /class="portal-footer"/);
    assert.match(head, /css\/portal-chrome\.css/);
    const css = source('public/css/portal-chrome.css');
    assert.match(css, /\.portal-brand-mark\s*\{[^}]*background:\s*var\(--mx-accent\)/);
    assert.match(css, /\.site-public \.btn\s*\{[^}]*border:\s*1px solid var\(--mx-button-secondary-border\)[^}]*border-radius:\s*var\(--mx-button-radius\)/);
    assert.match(css, /\.site-public \.btn\.primary\s*\{[^}]*background:\s*var\(--mx-button-primary-bg\)[^}]*color:\s*var\(--mx-button-primary-text\)/);
    assert.doesNotMatch(head, /\.btn\.primary\s*\{[^}]*linear-gradient/);
});

test('landing server status is a grouped member-style panel and hero motion does not hide text', () => {
    const view = source('resources/views/site/layout.blade.php');
    const head = source('resources/theme/server/public-head.blade.php');
    assert.match(view, /ThemeSurfaces::fragment\('public-head'/);
    const css = source('public/css/portal-chrome.css');
    assert.match(css, /\.site-public \.status-grid\s*\{[^}]*background:\s*var\(--mx-surface\)/);
    assert.match(css, /\.site-public \.status-grid \.row \+ \.row\s*\{[^}]*border-top:/);
    assert.doesNotMatch(head, /@keyframes mx-theme-enter\s*\{[^\n]*opacity:/);
    const landing = source('resources/views/landing.blade.php');
    for (const kind of ['hero', 'text', 'image', 'posters', 'status', 'faq', 'buttons', 'join', 'pages']) {
        assert.ok(landing.includes("@case('" + kind + "')"), kind);
    }
});
