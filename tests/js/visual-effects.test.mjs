import assert from 'node:assert/strict';
import test from 'node:test';
import { effectBudget, visualPreset } from '../../resources/theme/visual-effects.js';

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
