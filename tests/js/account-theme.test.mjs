import assert from 'node:assert/strict';
import test from 'node:test';
import { resolveThemeMode } from '../../resources/js/support/accountTheme.js';

test('account choice wins over browser and system defaults', () => {
    assert.equal(resolveThemeMode('dark', 'light', 'light'), 'dark');
    assert.equal(resolveThemeMode('light', 'dark', 'dark'), 'light');
    assert.equal(resolveThemeMode(null, 'dark', 'light'), 'dark');
    assert.equal(resolveThemeMode(null, null, 'dark'), 'dark');
    assert.equal(resolveThemeMode('purple', 'invalid', 'light'), 'light');
});
