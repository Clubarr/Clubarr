import assert from 'node:assert/strict';
import test from 'node:test';
import { previewOptions, resolveEffectPalette, visualPreset, nextEffectsRevision, setPortalEffects, startPortalEffectsSync, announceEffectsChange, getPortalEffects } from '../../resources/theme/visual-effects.js';

test('seasonal palettes support safe custom colors without changing invitation or theme tokens', () => {
    const defaults = visualPreset('christmas');
    assert.deepEqual(resolveEffectPalette(previewOptions({ preset: 'christmas' })), { colors: defaults.colors, ambient: defaults.ambient });
    const custom = previewOptions({ preset: 'christmas', palette: 'custom', color_primary: '#123456', color_secondary: '#ABCDEF' });
    assert.deepEqual(custom.colors, ['#123456', '#abcdef']);
    assert.deepEqual(resolveEffectPalette(custom), { colors: ['#123456', '#abcdef'], ambient: ['#123456', '#abcdef'] });
    assert.equal(previewOptions({ preset: 'christmas', palette: 'custom', color_primary: 'url(https://example.test)', color_secondary: '#abcdef' }).palette, undefined);
    const themed = resolveEffectPalette(previewOptions({ preset: 'halloween', palette: 'theme' }), name => ({ accent: '#aabbcc', 'accent-text': '#ddeeff', muted: '#667788' })[name]);
    assert.deepEqual(themed.colors, ['#aabbcc', '#ddeeff', '#667788']);
    assert.deepEqual(themed.ambient, ['#aabbcc', '#ddeeff']);
    const invite = resolveEffectPalette(previewOptions({ preset: 'invitation', palette: 'custom', colors: ['#123456', '#abcdef'] }), name => ({ accent: '#111111', 'accent-text': '#222222', muted: '#333333' })[name]);
    assert.deepEqual(invite, { colors: ['#111111', '#222222', '#333333'], ambient: [] });
});

test('each settings save creates a new revision even within the same millisecond', () => {
    assert.equal(nextEffectsRevision(null, 1000), '1000');
    assert.equal(nextEffectsRevision('1000', 1000), '1001');
    assert.equal(nextEffectsRevision('1001', 999), '1002');
    assert.equal(nextEffectsRevision('invalid', 1000), '1000');
});

test('live save events and restored pages refresh immediately, respect opt-out, and clean up listeners', async () => {
    const snapshots = ['christmas', 'halloween', 'new-year'];
    const requests = [];
    const storage = new Map();
    const browser = new EventTarget();
    const doc = Object.assign(new EventTarget(), {
        hidden: false,
        documentElement: { toggleAttribute(name, value) { assert.equal(name, 'data-effects-off'); assert.equal(value, true); } },
        body: { append() { assert.fail('Personal opt-out must prevent mounting the canvas'); } },
        querySelector: () => null,
    });
    const globals = {
        window: browser, document: doc,
        localStorage: { getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value) },
        fetch: async (url, options) => {
            requests.push({ url, options });
            return { ok: true, redirected: false, json: async () => ({ effects: [{ preset: snapshots[requests.length - 1] }] }) };
        },
    };
    const original = Object.fromEntries(Object.keys(globals).map(key => [key, Object.getOwnPropertyDescriptor(globalThis, key)]));
    for (const [key, value] of Object.entries(globals)) Object.defineProperty(globalThis, key, { configurable: true, value });
    let stop = () => {};
    try {
        setPortalEffects([], false);
        stop = startPortalEffectsSync('/visual-effects/member');
        announceEffectsChange();
        await new Promise(setImmediate);
        assert.equal(getPortalEffects()[0].preset, 'christmas');
        const event = Object.assign(new Event('storage'), { key: 'clubarr-seasonal-revision' });
        browser.dispatchEvent(event);
        await new Promise(setImmediate);
        assert.equal(getPortalEffects()[0].preset, 'halloween');
        browser.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: true }));
        await new Promise(setImmediate);
        assert.equal(getPortalEffects()[0].preset, 'new-year');
        assert.equal(requests.length, 3);
        assert.ok(requests.every(request => request.url === '/visual-effects/member' && request.options.cache === 'no-store'));
        stop();
        announceEffectsChange();
        await new Promise(setImmediate);
        assert.equal(requests.length, 3);
    } finally {
        stop();
        setPortalEffects([], false);
        for (const [key, descriptor] of Object.entries(original)) {
            if (descriptor) Object.defineProperty(globalThis, key, descriptor);
            else delete globalThis[key];
        }
    }
});
