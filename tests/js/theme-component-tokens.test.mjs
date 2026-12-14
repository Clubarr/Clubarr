import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { previewStyle } from '../../resources/theme/preview.js';
import { previewOptions } from '../../resources/js/support/themePreview.js';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('component tokens retain defaults and preview selected theme geometry', () => {
    const theme = { engine: 2, tokens: { light: { 'button-radius': '0px', 'button-height': '52px' }, dark: { 'button-radius': '8px', 'button-height': '1px' } } };
    assert.equal(previewStyle(theme, 'light', previewOptions(), 'public')['--tp-button-radius'], '0px');
    assert.equal(previewStyle(theme, 'dark', previewOptions(), 'member')['--tp-button-radius'], '8px');
    assert.equal(previewStyle(theme, 'light', previewOptions(), 'member')['--tp-button-height'], '52px');
    assert.equal(previewStyle(theme, 'dark', previewOptions(), 'member')['--tp-button-height'], '44px');
    assert.equal(previewStyle(theme, 'light', previewOptions(), 'admin')['--tp-button-radius'], '999px');
    assert.equal(previewStyle({}, 'dark', previewOptions(), 'member')['--tp-button-radius'], '10px');
});

test('public and member buttons consume theme-owned geometry with a core touch floor', () => {
    const css = source('public/css/portal-chrome.css');
    assert.match(css, /\.site-public \.btn\s*\{[^}]*min-height:\s*max\(2\.75rem, var\(--mx-button-height\)\)[^}]*border-radius:\s*var\(--mx-button-radius\)/);
    assert.match(css, /\.mx-btn-small\s*\{[^}]*min-height:\s*max\(2\.75rem, var\(--mx-button-height\)\)/);
    assert.match(source('public/css/member-tokens.css'), /--mx-button-radius:\s*10px/);
});

test('preview respects theme button presets without changing admin appearance', () => {
    const theme = { tokens: { light: { 'button-style': 'filled' }, dark: { 'button-style': 'outlined' } } };
    const filled = previewStyle(theme, 'light', previewOptions(), 'member');
    assert.equal(filled['--tp-primary-bg'], filled['--tp-secondary-bg']);
    assert.equal(filled['--tp-primary-text'], filled['--tp-secondary-text']);
    const outlined = previewStyle(theme, 'dark', previewOptions(), 'public');
    assert.equal(outlined['--tp-primary-bg'], 'transparent');
    assert.equal(outlined['--tp-primary-border'], outlined['--tp-secondary-border']);
    const admin = previewStyle(theme, 'light', previewOptions(), 'admin');
    assert.notEqual(admin['--tp-primary-bg'], admin['--tp-secondary-bg']);
});

test('link defaults cannot override theme-owned action foregrounds', () => {
    const css = source('resources/theme/member.css');
    assert.match(css, /:where\(\.mx a\)\s*\{\s*color:\s*inherit/);
    assert.doesNotMatch(css, /\.mx :where\(a\)\s*\{\s*color:\s*inherit/);
    assert.match(css, /background:\s*var\(--mx-ticket-accent-button-bg\)/);
});

test('preview of applying a theme respects only the target scope override', () => {
    const theme = { tokens: { dark: { 'button-style': 'filled' } } };
    const settings = { buttonStyles: { member: 'outlined', public: 'inherit' } };
    const render = scope => previewStyle(theme, 'dark', previewOptions(), scope, null, true, settings.buttonStyles);
    assert.equal(render('member')['--tp-primary-bg'], 'transparent');
    assert.equal(render('public')['--tp-secondary-bg'], render('public')['--tp-accent']);
    settings.buttonStyles.public = 'url(untrusted)';
    assert.equal(render('public')['--tp-secondary-bg'], render('public')['--tp-accent']);
    assert.notEqual(render('admin')['--tp-primary-bg'], 'transparent');
});

test('V3 preview accepts only shipped presets in each mode and scope', () => {
    const theme = { engine: 3, tokens: { light: { 'component-preset': 'editorial' }, dark: { 'component-preset': 'compact' } } };
    for (const scope of ['member', 'public', 'admin']) {
        assert.equal(previewStyle(theme, 'light', previewOptions(), scope)['--v3-gap'], '1rem');
        assert.equal(previewStyle(theme, 'dark', previewOptions(), scope)['--v3-gap'], '0.375rem');
    }
    for (const value of ['constructor', '__proto__', ['compact'], 'url(unsafe)']) {
        theme.tokens.light['component-preset'] = value;
        assert.equal(previewStyle(theme, 'light', previewOptions(), 'member')['--v3-gap'], undefined);
    }
    theme.engine = 2;
    assert.equal(previewStyle(theme, 'dark', previewOptions(), 'member')['--v3-gap'], undefined);
});

test('admin action geometry and style require explicit V3 opt-in', () => {
    const theme = { engine: 3, tokens: { dark: { 'button-style': 'outlined', 'button-radius': '5px', 'button-height': '52px' } } };
    const render = () => previewStyle(theme, 'dark', previewOptions(), 'admin', null, true, { member: 'filled' });
    assert.equal(render()['--tp-primary-bg'], 'transparent');
    assert.equal(render()['--tp-button-radius'], '5px');
    assert.equal(render()['--tp-button-height'], '52px');
    theme.engine = 2;
    assert.notEqual(render()['--tp-primary-bg'], 'transparent');
    assert.equal(render()['--tp-button-radius'], '999px');
});

test('explicit geometry wins over shared V3 defaults in the target preview', () => {
    const theme = { engine: 3, tokens: { light: { 'component-preset': 'editorial' } } };
    const render = () => previewStyle(theme, 'light', previewOptions(), 'public');
    assert.equal(render()['--tp-radius'], '0px');
    assert.equal(render()['--tp-card-padding'], '1.5rem');
    Object.assign(theme.tokens.light, { radius: '9px', 'card-padding': '18px' });
    assert.equal(render()['--tp-radius'], '9px');
    assert.equal(render()['--tp-card-padding'], '18px');
});

test('individual V3 tokens override presets independently of manifest key order', () => {
    const theme = { engine: 3, tokens: { light: { 'component-gap': '0.5rem', 'component-preset': 'editorial', 'chart-line-width': '4', 'component-padding': '2rem', 'component-corner-radius': '16px' }, dark: { 'component-preset': 'compact', 'component-gap': '1.25rem' } } };
    const render = (mode, scope = 'member') => previewStyle(theme, mode, previewOptions(), scope);
    assert.equal(render('light')['--v3-gap'], '0.5rem');
    assert.equal(render('light')['--v3-chart-line-width'], '4');
    assert.equal(render('light')['--tp-card-padding'], '2rem');
    assert.equal(render('light')['--tp-radius'], '16px');
    assert.equal(render('dark', 'admin')['--v3-gap'], '1.25rem');
    Object.assign(theme.tokens.light, { 'component-gap': 'url(unsafe)', 'component-padding': '999rem', radius: '8px', 'card-padding': '18px' });
    assert.equal(render('light')['--v3-gap'], '1rem');
    assert.equal(render('light')['--tp-radius'], '8px');
    assert.equal(render('light')['--tp-card-padding'], '18px');
    theme.engine = 2;
    assert.equal(render('light')['--v3-chart-line-width'], undefined);
});

test('individual token registry and manifest schema agree on all allowed values', () => {
    const registry = JSON.parse(source('resources/theme/component-tokens.json'));
    const schema = JSON.parse(source('docs/plugins/manifest.schema.json'));
    const keys = new Set();
    for (const [name, definition] of Object.entries(registry)) {
        assert.deepEqual(schema.$defs.tokens.properties[name].enum, definition.values, name);
        assert.ok(!keys.has(definition.key), definition.key);
        keys.add(definition.key);
        for (const mode of ['light', 'dark']) {
            const deny = schema.properties.theme.allOf[0].then.properties.tokens.properties[mode].not.anyOf;
            assert.ok(deny.some(rule => rule.required.includes(name)), name + ' legacy guard');
        }
    }
});

test('poster, panel and feedback capabilities round trip and preview independently', async () => {
    const { createStudioDraft, setStudioToken, exportStudioDraft, importStudioDraft } = await import('../../resources/theme/studio.js');
    let draft = createStudioDraft();
    for (const [key, value] of Object.entries({
        'poster-ratio': '4 / 5', 'poster-radius': '12px', 'feedback-duration': '120ms',
        'panel-tint': '6%', 'empty-border': 'dotted',
    })) {
        const name = 'component-' + key;
        draft = setStudioToken(draft, 'dark', name, value);
        const roundTrip = importStudioDraft(exportStudioDraft(draft));
        assert.equal(previewStyle(roundTrip, 'dark', previewOptions(), 'member')['--v3-' + key], value);
        assert.equal(previewStyle(roundTrip, 'light', previewOptions(), 'member')['--v3-' + key], undefined);
        assert.throws(() => setStudioToken(draft, 'light', name, value + ';display:none'));
    }
});
