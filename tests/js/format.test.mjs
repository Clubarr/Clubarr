import assert from 'node:assert/strict';
import test from 'node:test';
import { bytes, duration, initials, niceMax, number, relative, statusLabel, worst } from '../../resources/js/support/format.js';

test('missing values read as a dash, never "NaN" or "null"', () => {
    for (const fn of [number, bytes, duration, relative]) {
        assert.equal(fn(null), '—');
        assert.equal(fn(undefined), '—');
    }
});

test('sizes and durations are short and readable', () => {
    assert.equal(bytes(512), '512 B');
    assert.equal(bytes(1536), '1.5 KB');
    assert.equal(bytes(5 * 1024 ** 3), '5.0 GB');
    assert.equal(duration(250), '250 ms');
    assert.equal(duration(2500), '2.5 s');
    assert.equal(duration(125000), '2 min 5 s');
});

test('relative times count from now', () => {
    const now = Date.parse('2026-12-06T12:00:00Z');
    assert.match(relative('2026-12-06T11:57:00Z', now), /3 min/);
    assert.match(relative('2026-12-08T12:00:00Z', now), /2 days|in 2/);
});

test('the worst status wins and every status has a word', () => {
    assert.equal(worst(['ok', 'off', 'warn']), 'warn');
    assert.equal(worst(['ok', 'fail', 'warn']), 'fail');
    assert.equal(worst([]), 'ok');
    assert.equal(statusLabel('fail'), 'Failing');
    assert.equal(statusLabel('nonsense'), 'Unknown');
});

test('chart axes end on a round number at or above the data', () => {
    assert.equal(niceMax(0), 4);
    assert.equal(niceMax(17), 20);
    assert.equal(niceMax(130), 150);
    for (const v of [3, 9, 41, 999, 12345]) assert.ok(niceMax(v) >= v);
});

test('initials take the first two names', () => {
    assert.equal(initials('Lotte  Admin Person'), 'LA');
    assert.equal(initials(''), '');
});
