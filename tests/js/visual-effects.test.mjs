import assert from 'node:assert/strict';
import test from 'node:test';
import { effectBudget, visualPreset, previewOptions, effectsAllowed } from '../../resources/theme/visual-effects.js';

test('extreme has more particles than subtle and remains bounded', () => {
    assert.ok(effectBudget('extreme', 100, false) > effectBudget('subtle', 100, false));
    assert.ok(effectBudget('extreme', 100, true) < effectBudget('extreme', 100, false));
    assert.equal(effectBudget('extreme', 10000, false), effectBudget('extreme', 100, false));
});

test('each supported seasonal preset has a renderer', () => {
    for (const name of ['christmas', 'new-year', 'halloween', 'spring', 'easter', 'summer', 'autumn', 'valentine', 'invitation']) {
        assert.ok(visualPreset(name));
    }
    assert.equal(visualPreset('invalid'), null);
});

test('preview configuration is bounded and ignores invalid presets and values', () => {
    assert.deepEqual(previewOptions({ preset: 'invalid', intensity: 'invalid', density: 999, speed: -5, glow: 0 }), {
        preset: 'christmas', intensity: 'extreme', density: 100, speed: 10, glow: 0, depth: 100, decorations: true, wind: true,
    });
    assert.equal(previewOptions({ decorations: 'no', wind: 'no' }).decorations, false);
    assert.equal(previewOptions({ decorations: 'no', wind: 'no' }).wind, false);
});

test('explicit account preferences take precedence over a guest preference', () => {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage');
    Object.defineProperty(globalThis, 'localStorage', { configurable: true, value: { getItem: () => 'off' } });
    try {
        assert.equal(effectsAllowed(), false);
        assert.equal(effectsAllowed(true), true);
        assert.equal(effectsAllowed(false), false);
    } finally {
        if (original) Object.defineProperty(globalThis, 'localStorage', original);
        else delete globalThis.localStorage;
    }
});
