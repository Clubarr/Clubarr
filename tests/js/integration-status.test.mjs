import test from 'node:test';
import assert from 'node:assert/strict';
import { integrationGroups, matchingIntegrations } from '../../resources/js/support/integrationStatus.js';

const rows = [
    { name: 'Plex', status: 'ok' },
    { name: 'Jellyfin', status: 'stale' },
    { name: 'Silo', status: 'unknown' },
    { name: 'Radarr', status: 'fail' },
    { name: 'Sonarr', status: 'disabled' },
];

test('stale and unobserved connections are not counted as failures', () => {
    assert.deepEqual(integrationGroups(rows).map(group => group.count), [1, 1, 2, 1]);
    assert.deepEqual(matchingIntegrations(rows, 'fail', ''), [rows[3]]);
    assert.deepEqual(matchingIntegrations(rows, 'unknown', ''), [rows[1], rows[2]]);
});

test('filter and search combine without changing connection identity', () => {
    assert.deepEqual(matchingIntegrations(rows, 'unknown', 'SILO'), [rows[2]]);
    assert.deepEqual(matchingIntegrations(rows, 'ok', 'SILO'), []);
    assert.deepEqual(matchingIntegrations(rows, 'all', ''), rows);
});
