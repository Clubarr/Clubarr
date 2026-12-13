import assert from 'node:assert/strict';
import test from 'node:test';
import { createStudioDraft, setStudioToken, importStudioDraft, exportStudioDraft, studioDefinitions, setStudioEffect, studioEffects, importStudioManifest } from '../../resources/theme/studio.js';

test('studio independently edits and inherits settings per mode', () => {
    const original = createStudioDraft();
    let draft = setStudioToken(original, 'light', 'component-gap', '1rem');
    draft = setStudioToken(draft, 'dark', 'component-preset', 'editorial');
    assert.deepEqual(original.tokens, { light: {}, dark: {} });
    assert.equal(draft.tokens.light['component-gap'], '1rem');
    assert.equal(draft.tokens.dark['component-gap'], undefined);
    assert.equal(draft.tokens.dark['component-preset'], 'editorial');
    draft = setStudioToken(draft, 'light', 'component-gap', '');
    assert.equal(draft.tokens.light['component-gap'], undefined);
    assert.throws(() => setStudioToken(draft, 'night', 'component-gap', '1rem'));
    assert.throws(() => setStudioToken(draft, 'dark', 'component-gap', 'url(unsafe)'));
    assert.throws(() => setStudioToken(draft, 'dark', '__proto__', 'x'));
});

test('studio safely round trips a draft without losing modes or layout choices', () => {
    const draft = setStudioToken(createStudioDraft(), 'dark', 'layout-member-hero-columns', 'minmax(0, 1fr)');
    assert.deepEqual(importStudioDraft(exportStudioDraft(draft)), draft);
    assert.ok(studioDefinitions.some(item => item.name === 'button-style'));
    assert.ok(studioDefinitions.some(item => item.name === 'layout-admin-metric-width'));
    assert.throws(() => importStudioDraft('x'.repeat(32769)));
    for (const bad of [
        '{"engine":2,"base":"classic","tokens":{"light":{},"dark":{}}}',
        '{"engine":3,"base":"classic","tokens":{"light":{"component-gap":"var(--x)"},"dark":{}}}',
        '{"engine":3,"base":"classic","tokens":{"light":{"__proto__":"pollute"},"dark":{}}}',
        '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{},"admin":{}}}',
        '{"engine":3,"base":"classic","tokens":{"light":[],"dark":{}}}',
        '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}},"effects":{"unknown":"off"}}',
    ]) assert.throws(() => importStudioDraft(bad), bad);
});

test('Studio edits exact hex palettes, fonts and safe button geometry independently per mode', () => {
    let draft = setStudioToken(createStudioDraft(), 'light', 'accent', '#123456');
    draft = setStudioToken(draft, 'dark', 'background', '#101820');
    draft = setStudioToken(draft, 'dark', 'font', 'mono');
    draft = setStudioToken(draft, 'light', 'button-height', '64px');
    draft = setStudioToken(draft, 'light', 'button-radius', '999px');
    assert.deepEqual(importStudioDraft(exportStudioDraft(draft)), draft);
    assert.equal(draft.tokens.light.accent, '#123456');
    assert.equal(draft.tokens.dark.accent, undefined);
    assert.equal(draft.tokens.dark.font, 'mono');
    assert.throws(() => setStudioToken(draft, 'light', 'accent', 'red'));
    assert.throws(() => setStudioToken(draft, 'light', 'background', 'url(unsafe)'));
    assert.throws(() => setStudioToken(draft, 'light', 'button-height', '43px'));
    assert.throws(() => setStudioToken(draft, 'light', 'font', 'url(unsafe)'));
    assert.equal(setStudioToken(draft, 'light', 'accent', '').tokens.light.accent, undefined);
});

test('Studio effects are optional, global to the draft and restricted to shipped presets', () => {
    const original = createStudioDraft();
    let draft = setStudioEffect(original, 'motion', 'atmospheric');
    draft = setStudioEffect(draft, 'glow', 'strong');
    draft = setStudioEffect(draft, 'navigation', 'pill');
    assert.equal(original.effects, undefined);
    assert.deepEqual(importStudioDraft(exportStudioDraft(draft)), draft);
    assert.deepEqual(draft.effects, { motion: 'atmospheric', glow: 'strong', navigation: 'pill' });
    assert.equal(studioEffects.length, 7);
    assert.throws(() => setStudioEffect(draft, 'motion', 'url(unsafe)'));
    assert.throws(() => setStudioEffect(draft, '__proto__', 'off'));
    assert.throws(() => importStudioDraft('{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}},"effects":[]}'));
    draft = setStudioEffect(draft, 'motion', '');
    assert.equal(draft.effects.motion, undefined);
    draft = setStudioEffect(setStudioEffect(draft, 'glow', ''), 'navigation', '');
    assert.deepEqual(draft, original);
});

test('a V3 theme manifest can be imported as data without identity or executable fields', () => {
    const theme = { engine: 3, base: 'foyer', tokens: { dark: { 'component-gap': '1rem' } }, effects: { motion: 'subtle' } };
    const manifest = { id: 'vendor/theme', version: '1.0.0', type: 'theme', theme };
    const draft = importStudioManifest(JSON.stringify(manifest));
    assert.deepEqual(draft, { engine: 3, base: 'foyer', tokens: { light: {}, dark: { 'component-gap': '1rem' } }, effects: { motion: 'subtle' } });
    assert.equal(draft.id, undefined);
    assert.deepEqual(importStudioManifest(JSON.stringify({ type: 'theme', theme: { engine: 3, base: 'classic' } })), createStudioDraft());
    for (const bad of [
        { ...manifest, type: 'extension' },
        { ...manifest, provider: 'Vendor\\Provider' },
        { ...manifest, autoload: {} },
        { ...manifest, permissions: ['hooks'] },
        { ...manifest, theme: { ...theme, engine: 2 } },
        { ...manifest, theme: { ...theme, tokens: { night: {} } } },
        { ...manifest, theme: { ...theme, effects: { motion: 'url(unsafe)' } } },
    ]) assert.throws(() => importStudioManifest(JSON.stringify(bad)));
});
