import assert from 'node:assert/strict';
import test from 'node:test';
import { previewOptions, resolveEffectPalette, visualPreset, nextEffectsRevision } from '../../resources/theme/visual-effects.js';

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
