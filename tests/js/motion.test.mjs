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
