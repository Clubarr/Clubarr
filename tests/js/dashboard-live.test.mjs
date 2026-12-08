import assert from 'node:assert/strict';
import test from 'node:test';
import { dashboardLiveSummary, compactLivePicture } from '../../resources/js/support/dashboardLive.js';

const now = Date.parse('2026-01-01T10:00:00Z');
const picture = {
    at: new Date(now - 10000).toISOString(),
    servers: [{ id: 1, state: 'ok', streams: 10 }, { id: 2, state: 'unsupported', streams: null }],
    sessions: Array.from({ length: 10 }, (_, i) => ({ id: 's'+i, serverId: 1, decision: i === 9 ? 'transcode' : 'direct_play', stale: false })),
};
test('summary counts all measured sessions before limiting the preview', () => {
    const result = dashboardLiveSummary(picture, now, 60);
    assert.equal(result.totals.streams, 10);
    assert.equal(result.totals.transcode, 1);
    assert.equal(result.totals.measured, 1);
    assert.equal(result.totals.servers, 2);
    assert.equal(result.preview.length, 8);
    assert.equal(result.remaining, 2);
});
test('failed or stale observations never count as current streams', () => {
    for (const result of [dashboardLiveSummary(picture, now, 60, true), dashboardLiveSummary(picture, now + 200000, 60)]) {
        assert.equal(result.totals.streams, null);
        assert.equal(result.preview.length, 0);
        assert.equal(result.historical, 10);
    }
});
test('measured zero is distinct from no data or unsupported servers', () => {
    assert.equal(dashboardLiveSummary(null, now, 60).totals.streams, null);
    assert.equal(dashboardLiveSummary({ ...picture, servers: [picture.servers[1]], sessions: [] }, now, 60).totals.streams, null);
    assert.equal(dashboardLiveSummary({ ...picture, servers: [{ id: 1, state: 'ok', streams: 0 }], sessions: [] }, now, 60).totals.streams, 0);
});

test('compact summary retains full totals but expires all counts on failure or age', () => {
    const original = { at: picture.at, ...dashboardLiveSummary(picture, now, 60), currentRecords: 10 };
    assert.equal(compactLivePicture(original, now, 60).totals.streams, 10);
    assert.equal(compactLivePicture(original, now, 60).totals.transcode, 1);
    const stale = compactLivePicture(original, now, 60, true);
    assert.equal(stale.totals.streams, null);
    assert.equal(stale.preview.length, 0);
    assert.equal(stale.historical, 10);
    assert.equal(compactLivePicture(original, now + 200000, 60).totals.streams, null);
});

test('compact mixed coverage keeps measured zero and unavailable states distinct', () => {
    const original = {
        at: picture.at,
        servers: [{ id: 1, state: 'ok', streams: 0 }, { id: 2, state: 'failed', streams: null }, { id: 3, state: 'disabled', streams: null }, { id: 4, state: 'unsupported', streams: null }],
        totals: { streams: 0, measured: 1, servers: 4, directPlay: 0, directStream: 0, transcode: 0, unknown: 0, bandwidthKbps: 0, bandwidthKnown: 0, estimated: 0 },
        preview: [], remaining: 0, historical: 1, currentRecords: 0,
    };
    assert.equal(compactLivePicture(original, now, 60).totals.streams, 0);
    const expired = compactLivePicture(original, now + 200000, 60);
    assert.equal(expired.totals.streams, null);
    assert.deepEqual(expired.servers.map(server => server.state), ['stale', 'failed', 'disabled', 'unsupported']);
    assert.equal(expired.historical, 1);
});
