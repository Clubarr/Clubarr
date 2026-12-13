import assert from 'node:assert/strict';
import test from 'node:test';
import { createStudioDraft, setStudioToken, importStudioDraft, exportStudioDraft, studioDefinitions } from '../../resources/theme/studio.js';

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
        '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}},"effects":{}}',
    ]) assert.throws(() => importStudioDraft(bad), bad);
});
