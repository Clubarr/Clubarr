import assert from 'node:assert/strict';
import test from 'node:test';
import { trendWindow } from '../../resources/js/support/dashboardTrends.js';
import DashboardTrend from '../../resources/js/components/admin/DashboardTrend.vue';
import { render } from './stubs.mjs';

const rows = Array.from({ length: 12 }, (_, i) => ({ label: 'W'+(i+1), values: { value: i+1 } }));
const series = [{ key: 'value', label: 'New members' }];

test('range limits chart and excludes current partial bucket from equal-period comparison', () => {
    const result = trendWindow(rows, series, 4);
    assert.deepEqual(result.rows.map(row => row.label), ['W9', 'W10', 'W11', 'W12']);
    assert.equal(result.total, 42);
    assert.deepEqual(result.comparison, { count: 3, current: 30, previous: 21, delta: 9, percent: 43 });
});
test('insufficient history and zero baseline are not fabricated', () => {
    assert.equal(trendWindow(rows, series, 12).comparison, null);
    assert.equal(trendWindow([], series, 4).total, null);
    const zero = rows.map((row, i) => ({ ...row, values: { value: i < 8 ? 0 : 1 } }));
    assert.equal(trendWindow(zero, series, 4).comparison.percent, null);
});
test('missing or invalid counts are not treated as measured zero', () => {
    const invalid = rows.map((row, i) => i === 9 ? { ...row, values: { value: null } } : row);
    assert.equal(trendWindow(invalid, series, 4).total, null);
    assert.equal(trendWindow(invalid, series, 4).comparison, null);
});
test('job series are summed and current bucket is separate', () => {
    const jobs = Array.from({ length: 14 }, (_, i) => ({ label: 'D'+i, values: { done: i, failed: 1 } }));
    const result = trendWindow(jobs, [{ key: 'done' }, { key: 'failed' }], 7);
    assert.equal(result.total, 77);
    assert.equal(result.comparison.count, 6);
    assert.equal(result.comparison.current, 63);
    assert.equal(result.comparison.previous, 27);
});
test('trend renders a labelled range picker and actual selected values', async () => {
    const html = await render(DashboardTrend, { rows, series, title: 'New members', unit: 'weeks', ranges: [4,8,12] });
    assert.match(html, /aria-label="New members range"/);
    assert.match(html, /12 weeks/);
    assert.match(html, /78/);
    assert.match(html, /current period is partial/i);
    assert.match(html, /Not enough completed periods/);
    assert.match(html, /Inspect period/);
});
