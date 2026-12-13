import assert from 'node:assert/strict';
import test from 'node:test';
import { previewStyle, contrastRatio, previewContrast, isolatedPreviewStyle } from '../../resources/theme/preview.js';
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

test('preview contrast checks report flat-colour ratios without rounding a failure into a pass', () => {
    assert.equal(contrastRatio('#000000', '#ffffff'), 21);
    assert.equal(contrastRatio('#123456', '#123456'), 1);
    assert.equal(contrastRatio('url(unsafe)', '#ffffff'), null);
    const checks = previewContrast({
        '--tp-text': '#777777', '--tp-bg': '#ffffff', '--tp-surface': '#ffffff',
        '--tp-muted': '#000000', '--tp-accent-text': '#ffffff',
        '--tp-primary-bg': 'transparent', '--tp-primary-text': '#ffffff',
        '--tp-secondary-bg': '#000000', '--tp-secondary-text': '#ffffff',
    });
    assert.equal(checks.find(row => row.key === 'body').pass, false);
    assert.equal(checks.find(row => row.key === 'muted').pass, true);
    assert.equal(checks.find(row => row.key === 'primary').ratio, 1);
    assert.equal(checks.find(row => row.key === 'secondary').ratio, 21);
});

test('Studio exposes preview width and contrast diagnostics without applying the draft', async () => {
    const theme = { engine: 3, base: 'classic', tokens: { light: {}, dark: {} } };
    const html = await render(ThemePreview, { theme, name: 'Draft', fixedMode: 'light', previewOnly: true });
    assert.match(html, /Preview width/);
    assert.match(html, /data-preview-width="auto"/);
    assert.match(html, /Flat colour contrast/);
    assert.doesNotMatch(html, />Apply theme</);
});

test('Studio effects preview resolves navigation and wide layout but admin remains unaffected', () => {
    const theme = { engine: 3, effects: { glow: 'strong', motion: 'atmospheric', navigation: 'pill', layout: 'wide' } };
    const options = previewOptions();
    const member = previewStyle(theme, 'dark', options, 'member');
    assert.equal(member['--tp-nav-radius'], '999px');
    assert.equal(member['--tp-layout-max'], '90rem');
    assert.equal(member['--tp-motion'], 'tp-reveal');
    const admin = previewStyle(theme, 'dark', options, 'admin');
    assert.equal(admin['--tp-nav-radius'], '0px');
    assert.equal(admin['--tp-layout-max'], '72rem');
    assert.equal(admin['--tp-motion'], 'none');
    assert.equal(previewStyle(theme, 'dark', options, 'member', null, false)['--tp-motion'], 'none');
});

test('preview resets every unresolved V3 variable rather than inheriting the surrounding theme', () => {
    const style = isolatedPreviewStyle({ engine: 3, tokens: { light: { 'component-gap': '1rem' }, dark: {} } }, 'light', previewOptions(), 'member');
    assert.equal(style['--v3-gap'], '1rem');
    assert.equal(style['--v3-dialog-width'], 'initial');
    assert.equal(style['--v3-layout-member-library-width'], 'initial');
    assert.equal(style['--v3-workflow-palette-width'], 'initial');
    assert.equal(style['--v3-success-glyph-plain'], 'initial');
});

test('studio previews additional layout and component controls without applying the theme', async () => {
    const html = await render(ThemePreview, { theme: { engine: 3, base: 'classic', tokens: { light: {}, dark: {} } }, name: 'Draft', fixedMode: 'light', previewOnly: true, settings: { animations: false } });
    for (const sample of ['notice', 'empty', 'skeleton', 'dialog', 'metrics', 'libraries', 'requests']) {
        assert.match(html, new RegExp('class="tp-sample-' + sample + '"'));
    }
    assert.match(html, /Global animations are turned off/);
    assert.doesNotMatch(html, />Apply theme</);
});
