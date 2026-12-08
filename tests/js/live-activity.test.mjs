import assert from 'node:assert/strict';
import test from 'node:test';
import { currentPicture, liveTotals, matchesStream, viewerKey } from '../../resources/js/support/liveActivity.js';

const now = Date.parse('2026-01-01T10:00:00Z');
const at = new Date(now - 30000).toISOString();
const picture = { at, servers: [{ id: 1, type: 'plex', state: 'ok', streams: 2 }, { id: 2, type: 'silo', state: 'unsupported', streams: null }], sessions: [
    { serverId: 1, memberId: 7, username: 'Alice', decision: 'direct_play', bandwidthKbps: 2000, state: 'playing', title: 'Movie' },
    { serverId: 1, username: 'Bob', decision: null, bitrateKbps: 3000, state: 'paused', title: 'Show' },
] };

test('only a fresh successful observation is current, including measured zero', () => {
    const current = currentPicture(picture, now, 60, false);
    assert.equal(current.servers[0].state, 'ok');
    assert.equal(current.sessions.length, 2);
    assert.equal(current.sessions[0].stale, false);
    const stale = currentPicture(picture, now + 180000, 60, false);
    assert.equal(stale.servers[0].state, 'stale');
    assert.equal(stale.servers[0].streams, null);
    assert.ok(stale.sessions.every(s => s.stale));
    assert.equal(currentPicture(picture, now, 60, true).servers[0].state, 'stale');
    assert.equal(currentPicture({ ...picture, at: null }, now, 60).servers[0].state, 'unknown');
    assert.equal(liveTotals([{ id: 1, state: 'ok', streams: 0 }], []).streams, 0);
    assert.equal(liveTotals([{ id: 2, state: 'unsupported', streams: null }], []).streams, null);
});

test('metrics are scoped and bandwidth coverage is not fabricated', () => {
    const totals = liveTotals(picture.servers, picture.sessions);
    assert.equal(totals.streams, 2);
    assert.equal(totals.directPlay, 1);
    assert.equal(totals.unknown, 1);
    assert.equal(totals.paused, 1);
    assert.equal(totals.bandwidthKbps, 5000);
    assert.equal(totals.estimated, 1);
    assert.equal(totals.bandwidthKnown, 2);
    assert.equal(liveTotals(picture.servers, picture.sessions.map(s => ({ ...s, bandwidthKbps: null, bitrateKbps: null }))).bandwidthKbps, null);
    assert.equal(liveTotals(picture.servers, picture.sessions.slice(0, 1)).unknown, 1);
    assert.equal(liveTotals(picture.servers, picture.sessions.slice(0, 1)).bandwidthKnown, 1);
    assert.equal(liveTotals([picture.servers[1]], picture.sessions).streams, null);
});

test('viewer identity uses member ID or server-scoped username and excludes unidentified sessions', () => {
    assert.equal(viewerKey({ memberId: 7, serverId: 2, username: 'x' }), viewerKey({ memberId: 7, serverId: 1, username: 'y' }));
    assert.notEqual(viewerKey({ serverId: 1, username: 'same' }), viewerKey({ serverId: 2, username: 'same' }));
    assert.equal(viewerKey({ serverId: 1 }), null);
});
test('search and unknown decision filter work without interpreting unsupported values', () => {
    assert.ok(matchesStream(picture.sessions[0], { search: 'mOvIe' }));
    assert.ok(matchesStream(picture.sessions[1], { decision: 'unknown', search: 'bob' }));
    assert.ok(matchesStream({ ...picture.sessions[1], decision: 'unsupported' }, { decision: 'unknown' }));
    assert.ok(!matchesStream(picture.sessions[0], { decision: 'transcode' }));
    assert.ok(!matchesStream({ ...picture.sessions[0], stale: true }, { currentOnly: true }));
});
