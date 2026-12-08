import assert from 'node:assert/strict';
import test from 'node:test';
import { shouldRefreshBadges } from '../../resources/js/support/polling.js';

test('badge refresh coalesces adjacent focus and visibility events', () => {
    const state = { now: 10000, lastStarted: 9000, hidden: false, pending: false, hasUrl: true };
    assert.equal(shouldRefreshBadges(state), false);
    assert.equal(shouldRefreshBadges({ ...state, now: 14000 }), true);
    assert.equal(shouldRefreshBadges({ ...state, now: 14000, pending: true }), false);
    assert.equal(shouldRefreshBadges({ ...state, now: 14000, hidden: true }), false);
    assert.equal(shouldRefreshBadges({ ...state, now: 14000, hasUrl: false }), false);
    assert.equal(shouldRefreshBadges({ ...state, lastStarted: -Infinity }), true);
});
