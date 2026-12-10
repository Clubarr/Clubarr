import assert from 'node:assert/strict';
import test from 'node:test';
import { pollDelays, shouldPoll } from '../../resources/js/support/orderStatus.js';

test('polling backs off, is bounded and stops on terminal states', () => {
    const delays = pollDelays();
    assert.ok(delays.length <= 12, 'bounded');
    assert.ok(delays.every((d, i) => i === 0 || d >= delays[i - 1]), 'non-decreasing');
    assert.ok(delays.reduce((a, b) => a + b, 0) <= 180_000, 'at most three minutes in total');
    assert.equal(shouldPoll({ terminal: false }, 0), true);
    assert.equal(shouldPoll({ terminal: true }, 0), false);
    assert.equal(shouldPoll({ terminal: false }, delays.length), false);
});
