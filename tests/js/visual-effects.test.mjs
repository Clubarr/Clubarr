import assert from 'node:assert/strict';
import test from 'node:test';
import { effectBudget, visualPreset, previewOptions, effectsAllowed, effectViewport, showEffectsToggle, createEffectsRefresh } from '../../resources/theme/visual-effects.js';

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

test('portal effects avoid visible top and bottom navigation', () => {
    assert.deepEqual(effectViewport(800, [{ top: 0, bottom: 64 }], [{ top: 728, bottom: 800 }]), { top: 64, bottom: 728 });
    assert.deepEqual(effectViewport(800, [{ top: -64, bottom: 0 }], [{ top: 0, bottom: 0 }]), { top: 0, bottom: 800 });
    assert.deepEqual(effectViewport(50, [{ top: 0, bottom: 60 }], [{ top: 20, bottom: 50 }]), { top: 50, bottom: 50 });
});

test('the corner toggle stays available when personal effects are disabled', () => {
    assert.equal(showEffectsToggle([{ preset: 'christmas' }]), true);
    assert.equal(showEffectsToggle([]), false);
    assert.equal(showEffectsToggle([], { key: 'valid-invite' }), true);
});

test('live refresh ignores outdated and malformed snapshots and never overlaps requests', async () => {
    const pending = [];
    const applied = [];
    const refresh = createEffectsRefresh({ request: signal => new Promise(resolve => pending.push({ resolve, signal })), apply: effects => applied.push(effects) });
    const first = refresh.run();
    await refresh.run();
    assert.equal(pending.length, 1);
    refresh.cancel();
    const second = refresh.run();
    pending[0].resolve({ effects: [{ preset: 'christmas' }] });
    await first;
    assert.deepEqual(applied, []);
    pending[1].resolve({ effects: [{ preset: 'halloween' }] });
    await second;
    assert.deepEqual(applied, [[{ preset: 'halloween' }]]);
    const third = refresh.run();
    pending[2].resolve({ effects: 'invalid' });
    await third;
    assert.equal(applied.length, 1);
    const fourth = refresh.run();
    pending[3].resolve({ effects: [] });
    await fourth;
    assert.deepEqual(applied.at(-1), []);
});
