import assert from 'node:assert/strict';
import test from 'node:test';
import { periodQuery, rankObserved, searchObserved, sectionUrl, coveragePercent } from '../../resources/js/support/insightsV2.js';

test('changing server retains the committed period, not an unsaved draft', () => {
    assert.deepEqual(periodQuery({ range: 'custom', from: '2026-01-02T00:00:00+00:00', to: '2026-01-06T23:59:59+00:00' }), { range: 'custom', from: '2026-01-02', to: '2026-01-06' });
    assert.deepEqual(periodQuery({ range: '30d' }), { range: '30d' });
});

test('ranking does not mutate input or invent unknown watch time', () => {
    const rows = [{ name: 'Unknown', hours: null }, { name: 'Zero', hours: 0 }, { name: 'Known', hours: 4 }];
    assert.deepEqual(rankObserved(rows, 'hours').map(r => r.name), ['Known', 'Zero', 'Unknown']);
    assert.equal(rows[0].name, 'Unknown');
});

test('search filters only the supplied rows and combines status and name', () => {
    const rows = [{ name: 'Plex Home', status: 'ok' }, { name: 'Plex Lab', status: 'fail' }, { name: 'Silo', status: 'unknown' }];
    assert.deepEqual(searchObserved(rows, ' plex ', 'fail').map(r => r.name), ['Plex Lab']);
    assert.equal(searchObserved(rows, 'silo').length, 1);
    assert.deepEqual(searchObserved(null, ''), []);
});

test('section export preserves period and does not change all-section links', () => {
    const url = '/admin/reports/export?range=custom&from=2026-01-02&to=2026-01-06';
    assert.equal(sectionUrl(url, 'all'), url);
    assert.equal(sectionUrl(url, 'members'), url + '&section=members');
    assert.equal(sectionUrl('/admin/reports/export', 'a&b'), '/admin/reports/export?section=a%26b');
});

test('coverage distinguishes zero observed from unavailable and rejects impossible counts', () => {
    assert.equal(coveragePercent(0, 10), 0);
    assert.equal(coveragePercent(5, 10), 50);
    assert.equal(coveragePercent(0, 0), null);
    assert.equal(coveragePercent(null, 10), null);
    assert.equal(coveragePercent(11, 10), null);
});
