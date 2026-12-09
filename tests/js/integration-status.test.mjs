import test from 'node:test';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { configuredConnections, groupedConnections, integrationGroups, matchingIntegrations } from '../../resources/js/support/integrationStatus.js';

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

test('unused catalogue entries are hidden by default but disabled configured connections remain', () => {
    const unused = { id: 'missing:plex', status: 'unconfigured' };
    assert.deepEqual(configuredConnections([...rows, unused], false), rows);
    assert.deepEqual(configuredConnections([...rows, unused], true), [...rows, unused]);
});

test('shared cards retain independent connection identities and never group by host alone', () => {
    const first = { id: 'arr:1:movie', shared_group: 'arr:1:movie', endpoint: 'http://arr:7878' };
    const second = { id: 'arr:2:movie', shared_group: 'arr:1:movie', endpoint: 'http://arr:7878' };
    const other = { id: 'arr:3:movie', shared_group: 'arr:3:movie', endpoint: 'http://arr:7878' };
    const global = { id: 'global:radarr', endpoint: 'http://arr:7878' };
    assert.deepEqual(groupedConnections([first, second, other, global]).map(group => group.members), [[first, second], [other], [global]]);
    assert.deepEqual(groupedConnections([second])[0].members, [second]);
});

test('integration editor uses a native modal rather than an offscreen inline panel', () => {
    const source = readFileSync(new URL('../../resources/js/pages/IntegrationSettings.vue', import.meta.url), 'utf8');
    assert.match(source, /<dialog ref="editorDialog"/);
    assert.match(source, /editorDialog\.value\?\.showModal\(\)/);
    assert.match(source, /watch\(editorOpen, syncEditorDialog, \{ flush: 'post' \}\)/);
    assert.match(source, /@cancel\.prevent="closeEditor"/);
    assert.doesNotMatch(source, /serviceSelect\.value\?\.focus/);
    assert.doesNotMatch(source, /<Panel v-if="editorOpen"/);
});
