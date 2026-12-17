import assert from 'node:assert/strict';
import test from 'node:test';
import { connectionTestState, preferSavedIntegration } from '../../resources/js/support/integrationEditor.js';

test('a superseded or closed connection test cannot publish feedback', () => {
    const state = connectionTestState();
    const first = state.begin();
    state.invalidate();
    const second = state.begin();
    assert.equal(state.current(first), false);
    assert.equal(state.current(second), true);
    state.invalidate();
    assert.equal(state.current(second), false);
});
test('new routing prefers the existing canonical integration, legacy settings stay explicit', () => {
    assert.equal(preferSavedIntegration({ enabled: false, usesIntegration: false, integrationUrl: 'http://arr', url: '' }), true);
    assert.equal(preferSavedIntegration({ enabled: true, usesIntegration: false, integrationUrl: 'http://arr', url: 'http://other' }), false);
    assert.equal(preferSavedIntegration({ enabled: false, usesIntegration: false, integrationUrl: 'http://arr', url: 'http://other' }), false);
    assert.equal(preferSavedIntegration({ usesIntegration: true, integrationUrl: null }), true);
    assert.equal(preferSavedIntegration({ usesIntegration: false, integrationUrl: null }), false);
});
