import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { previewStyle, previewOptions } from '../../resources/js/support/themePreview.js';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('component tokens retain defaults and preview selected theme geometry', () => {
    const theme = { engine: 2, tokens: { light: { 'button-radius': '0px', 'button-height': '52px' }, dark: { 'button-radius': '8px', 'button-height': '1px' } } };
    assert.equal(previewStyle(theme, 'light', previewOptions(), 'public')['--tp-button-radius'], '0px');
    assert.equal(previewStyle(theme, 'dark', previewOptions(), 'member')['--tp-button-radius'], '8px');
    assert.equal(previewStyle(theme, 'light', previewOptions(), 'member')['--tp-button-height'], '52px');
    assert.equal(previewStyle(theme, 'dark', previewOptions(), 'member')['--tp-button-height'], '44px');
    assert.equal(previewStyle(theme, 'light', previewOptions(), 'admin')['--tp-button-radius'], '999px');
    assert.equal(previewStyle({}, 'dark', previewOptions(), 'member')['--tp-button-radius'], '999px');
});

test('public and member buttons consume theme-owned geometry with a core touch floor', () => {
    const css = source('public/css/portal-chrome.css');
    assert.match(css, /\.site-public \.btn\s*\{[^}]*min-height:\s*max\(2\.75rem, var\(--mx-button-height\)\)[^}]*border-radius:\s*var\(--mx-button-radius\)/);
    assert.match(css, /\.mx-btn-small\s*\{[^}]*min-height:\s*max\(2\.75rem, var\(--mx-button-height\)\)/);
    assert.match(source('public/css/member-tokens.css'), /--mx-button-radius:\s*999px/);
});
