import assert from 'node:assert/strict';
import test from 'node:test';
import { previewStyle } from '../../resources/theme/preview.js';
import { previewOptions, applyPayload } from '../../resources/js/support/themePreview.js';

test('preview style uses known safe tokens and rejects injected CSS', () => {
    const theme = { engine: 2, tokens: { dark: { background: '#11151b', accent: '#d7b17b', surface: 'url(https://evil.example/)', radius: '12px', font: 'system', arbitrary: '#ffffff' } }, effects: { glow: 'strong', motion: 'atmospheric' } };
    const style = previewStyle(theme, 'dark', previewOptions(), 'member');
    assert.equal(style['--tp-bg'], '#11151b');
    assert.equal(style['--tp-accent'], '#d7b17b');
    assert.equal(style['--tp-radius'], '12px');
    assert.ok(!JSON.stringify(style).includes('evil.example'));
    assert.equal(style['--tp-glow'], '30%');
    assert.equal(previewStyle(theme, 'dark', { ...previewOptions(), glow: false }, 'member')['--tp-glow'], '0%');
    assert.equal(previewStyle(theme, 'dark', previewOptions(), 'admin')['--tp-glow'], '0%');
    assert.equal(previewStyle(theme, 'dark', previewOptions(), 'member', '#245678')['--tp-accent'], '#245678');
});

test('applying a scope never changes global effects unless explicitly requested', () => {
    const opts = { ...previewOptions(), intensity: 'immersive', motion: false };
    assert.deepEqual(applyPayload('clubarr/theme-cinema', '1.1.0', 'member', opts, false), { id: 'clubarr/theme-cinema', version: '1.1.0', scope: 'member' });
    assert.deepEqual(applyPayload('clubarr/theme-cinema', '1.1.0', 'public', opts, true), { id: 'clubarr/theme-cinema', version: '1.1.0', scope: 'public', effects: { glow: true, glass: true, motion: false, posters: true }, intensity: 'immersive' });
    assert.deepEqual(applyPayload('clubarr/theme-cinema', '1.1.0', 'admin', opts, true), { id: 'clubarr/theme-cinema', version: '1.1.0', scope: 'admin' });
});

import ThemePreview from '../../resources/js/components/admin/ThemePreview.vue';
import { render } from './stubs.mjs';

test('gallery renders an isolated illustrative sample without a member or admin shell', async () => {
    const html = await render(ThemePreview, { theme: { engine: 2, tokens: { dark: { background: '#11151b' } }, effects: { motion: 'atmospheric' } }, name: 'Cinema', id: 'clubarr/theme-cinema', version: '1.1.0', enabled: false, compatible: true, settings: {}, applyUrl: '/admin/plugins/theme' });
    assert.match(html, /Illustrative preview, not a live page/);
    assert.match(html, /--tp-bg:#11151b/);
    assert.match(html, /disabled[^>]*>Apply theme/);
    assert.doesNotMatch(html, /class="mx(?: |")/);
    assert.doesNotMatch(html, /class="cx(?: |")/);
});

test('Studio preview includes isolated form, status, layout and real chart samples', async () => {
    const theme = { engine: 3, base: 'classic', tokens: { light: { 'component-preset': 'editorial', 'chart-line-width': '4', 'layout-member-action-columns': 'minmax(0, 1fr)' }, dark: {} } };
    const html = await render(ThemePreview, { theme, name: 'Draft', fixedMode: 'light', previewOnly: true });
    assert.match(html, /class="tp-sample-form"/);
    assert.match(html, /class="tp-sample-status"/);
    assert.match(html, /class="tp-sample-layout"/);
    assert.match(html, /class="tp-sample-charts"/);
    assert.match(html, /--v3-chart-line-width:4/);
    assert.match(html, /--v3-layout-member-action-columns:minmax\(0, 1fr\)/);
    assert.match(html, /class="ca-chart"/);
    assert.doesNotMatch(html, />Apply theme</);
});

test('preview resolves each semantic glyph independently and preserves defaults for other roles', () => {
    const theme = { engine: 3, tokens: { light: { 'component-status-success-glyph': 'plain', 'component-status-error-glyph': 'circle' }, dark: { 'component-status-warning-glyph': 'plain' } } };
    const light = previewStyle(theme, 'light', previewOptions(), 'member');
    const dark = previewStyle(theme, 'dark', previewOptions(), 'admin');
    assert.equal(light['--v3-success-glyph-circle'], 'none');
    assert.equal(light['--v3-success-glyph-plain'], 'inline-block');
    assert.equal(light['--v3-error-glyph-circle'], 'inline-block');
    assert.equal(light['--v3-warning-glyph-plain'], undefined);
    assert.equal(dark['--v3-warning-glyph-circle'], 'none');
    assert.equal(dark['--v3-success-glyph-plain'], undefined);
});
