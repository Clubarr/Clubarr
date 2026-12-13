import assert from 'node:assert/strict';
import test from 'node:test';
import { memberStatColumn, memberStatMeter } from '../../resources/theme/measurements.js';

test('member statistical measurements preserve the visible minimum and cap overflow', () => {
    assert.deepEqual(memberStatColumn(0, 10), { height: '0%' });
    assert.deepEqual(memberStatColumn(0.01, 10), { height: '2%' });
    assert.deepEqual(memberStatColumn(5, 10), { height: '50%' });
    assert.deepEqual(memberStatColumn(20, 10), { height: '100%' });
    assert.deepEqual(memberStatMeter(0.01, 10), { width: '3%' });
    assert.deepEqual(memberStatMeter(5, 10), { width: '50%' });
    assert.deepEqual(memberStatMeter(20, 10), { width: '100%' });
    for (const [value, max] of [[NaN, 10], [Infinity, 10], [-1, 10], [1, 0], [1, NaN], ['1; color:red', 10]]) {
        assert.deepEqual(memberStatColumn(value, max), { height: '0%' });
        assert.deepEqual(memberStatMeter(value, max), { width: '0%' });
    }
});
