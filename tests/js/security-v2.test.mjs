import assert from 'node:assert/strict';
import test from 'node:test';
import { filterDevices, filterRisks, riskObservation, eventQuery } from '../../resources/js/support/securityV2.js';

test('device filters combine visible fields and status without searching IP addresses', () => {
    const devices = [{ name: 'TV', server: 'Plex', blocked: true, trusted: false, ip: '192.0.2.1' }, { name: 'TV', server: 'Silo', trusted: true }, { name: 'Phone' }];
    assert.deepEqual(filterDevices(devices, 'tv', 'blocked'), [devices[0]]);
    assert.deepEqual(filterDevices(devices, 'silo', 'trusted'), [devices[1]]);
    assert.deepEqual(filterDevices(devices, '192.0.2.1'), []);
    assert.deepEqual(filterDevices(devices, '', 'untrusted'), [devices[2]]);
});

test('risk list search preserves order and filters only returned rows', () => {
    const rows = [{ member: { name: 'Anna' }, score: 90 }, { member: { name: 'Bob' }, score: 80 }];
    assert.deepEqual(filterRisks(rows, ' anna '), [rows[0]]);
    assert.equal(rows.length, 2);
});

test('risk timestamp distinguishes absent and expired observations', () => {
    const now = Date.parse('2026-12-08T12:00:00Z');
    assert.equal(riskObservation(null, now), 'unknown');
    assert.equal(riskObservation('2026-12-08T13:00:00Z', now), 'unknown');
    assert.equal(riskObservation('2026-12-08T11:00:00Z', now), 'recent');
    assert.equal(riskObservation('2026-12-08T08:00:00Z', now), 'stale');
});

test('event filter reset preserves no accidental query or pagination', () => {
    assert.deepEqual(eventQuery({ status: 'active', severity: 'critical', type: 'login', page: 4 }, ' Anna ', { severity: '' }), { status: 'active', type: 'login', q: 'Anna' });
    assert.deepEqual(eventQuery({}, '', { status: 'active' }), { status: 'active' });
});
