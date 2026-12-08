import assert from 'node:assert/strict';
import test from 'node:test';
import { accountOverview, filterAccounts, filterTitles, portalVisible } from '../../resources/js/support/memberPortalV3.js';

test('watchable accounts require a real playback link and active state', () => {
    const rows = [{ status: 'active', watch: 'https://example.com' }, { status: 'active' }, { status: 'pending' }, { status: 'inactive', watch: 'https://example.com' }];
    assert.deepEqual(accountOverview(rows), { total: 4, watchable: 1, pending: 1 });
});
test('server filters support all four providers and preserve order', () => {
    const rows = ['Plex', 'Jellyfin', 'Emby', 'Silo'].map((type, id) => ({ id, type, name: 'Home', status: 'active' }));
    assert.deepEqual(filterAccounts(rows, ' silo ', 'active'), [rows[3]]);
    assert.deepEqual(filterAccounts(rows, 'home'), rows);
    assert.deepEqual(filterAccounts(rows, '', 'pending'), []);
});
test('title search uses visible titles, not playback addresses', () => {
    const rows = [{ title: 'Arrival', watch: 'secret' }, { name: 'Dune' }];
    assert.deepEqual(filterTitles(rows, 'dun'), [rows[1]]);
    assert.deepEqual(filterTitles(rows, 'secret'), []);
});
test('visibility defaults on and only explicit false hides a section', () => {
    assert.equal(portalVisible({}, 'statistics'), true);
    assert.equal(portalVisible({ statistics: false }, 'statistics'), false);
    assert.equal(portalVisible({ statistics: false }, 'library'), true);
});
