import assert from 'node:assert/strict';
import test from 'node:test';
import { motionDuration, counterFrame } from '../../resources/js/support/motion.js';

test('motion intensity only permits built-in finite durations', () => {
    assert.equal(motionDuration('subtle'), 360);
    assert.equal(motionDuration('balanced'), 650);
    assert.equal(motionDuration('immersive'), 950);
    assert.equal(motionDuration('off'), 0);
    assert.equal(motionDuration(null), 0);
    assert.equal(motionDuration('anything'), 0);
    assert.equal(motionDuration('constructor'), 0);
});

test('the counter stays within its real endpoints and reaches the exact target', () => {
    assert.equal(counterFrame(0, 100, -1), 0);
    assert.ok(counterFrame(0, 100, .5) > 50);
    assert.ok(counterFrame(0, 100, .5) < 100);
    assert.equal(counterFrame(0, 100, 1), 100);
    assert.equal(counterFrame(20, 7, 2), 7);
    assert.equal(counterFrame(0, 0, .5), 0);
});

import { readFileSync } from 'node:fs';
import MotionMetric from '../../resources/js/components/member/MotionMetric.vue';
import { render } from './stubs.mjs';

test('motion metric preserves the exact value in SSR and for assistive technology', async () => {
    const html = await render(MotionMetric, { value: 42, format: n => n + ' plays', profile: 'balanced' });
    assert.match(html, /aria-hidden="true">42 plays/);
    assert.match(html, /class="mx-sr">42 plays/);
    const still = await render(MotionMetric, { value: 42, format: n => n + ' plays' });
    assert.match(still, /42 plays/);
    assert.doesNotMatch(still, /aria-hidden/);
});

test('atmosphere stylesheet scopes animation to opt-in themes and reduced-motion safe media', () => {
    const css = readFileSync(new URL('../../public/css/motion-atmosphere.css', import.meta.url), 'utf8');
    assert.match(css, /@media \(prefers-reduced-motion: no-preference\)/);
    assert.match(css, /@media \(forced-colors: active\)/);
    assert.ok(css.includes('.mx[data-atmosphere]'));
    assert.ok(css.includes('pointer-events: none'));
    assert.doesNotMatch(css, /\binfinite\b/);
});
