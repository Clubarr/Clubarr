import assert from 'node:assert/strict';
import test from 'node:test';
import { installedCounts, filterInstalled, filterMarketplace, approvalKey, settingsPayload } from '../../resources/js/support/pluginMarketplaceV2.js';

test('installed counts keep errors and updates separate from enabled state', () => {
    const rows = [{ state: 'enabled', compatible: true, update: {} }, { state: 'failed', compatible: false }, { state: 'disabled', compatible: true }];
    assert.deepEqual(installedCounts(rows), { total: 3, enabled: 1, failed: 1, updates: 1, incompatible: 1 });
    assert.equal(installedCounts([]).total, 0);
});

test('installed filters combine name, state, and type', () => {
    const rows = [{ name: 'Cinema', type: 'theme', state: 'enabled' }, { name: 'Cinema Extra', type: 'extension', state: 'failed' }];
    assert.deepEqual(filterInstalled(rows, ' cinema ', 'enabled', 'theme'), [rows[0]]);
    assert.deepEqual(filterInstalled(rows, '', 'failed'), [rows[1]]);
});

test('marketplace filters distinguish compatible offers from installed plugins', () => {
    const rows = [{ name: 'Cinema', type: 'theme', latest: '1.0', installed: '0.9', update: '1.0', categories: ['themes'] }, { name: 'Other', type: 'theme', latest: null, categories: ['themes'] }];
    assert.deepEqual(filterMarketplace(rows, { type: 'theme', availability: 'updates' }), [rows[0]]);
    assert.deepEqual(filterMarketplace(rows, { availability: 'compatible' }), [rows[0]]);
    assert.deepEqual(filterMarketplace(rows, { availability: 'available' }), [rows[1]]);
    assert.deepEqual(filterMarketplace(rows, { query: 'nothing' }), []);
});

test('trust is specific to source, identity, version and checksum', () => {
    const entry = { source: 'bundled', id: 'clubarr/theme' };
    const version = { version: '1.0.0', sha256: 'a' };
    const key = approvalKey(entry, version);
    assert.notEqual(key, approvalKey(entry, { ...version, version: '2.0.0' }));
    assert.notEqual(key, approvalKey(entry, { ...version, sha256: 'b' }));
    assert.notEqual(key, approvalKey({ ...entry, source: 'https://example.org' }, version));
});

test('configuration payload excludes blank secrets and unrecognized fields', () => {
    const fields = [{ name: 'token', type: 'secret' }, { name: 'enabled', type: 'boolean' }];
    assert.deepEqual(settingsPayload(fields, { token: '', enabled: false, extra: 'x' }), { enabled: false });
    assert.deepEqual(settingsPayload(fields, { token: 'new', enabled: true }), { token: 'new', enabled: true });
});
