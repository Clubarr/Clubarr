import assert from 'node:assert/strict';
import test from 'node:test';
import { communityTabs, communityEntries } from '../../resources/js/support/communityV2.js';

test('community navigation respects settings and the actual wishes route', () => {
    const urls = { club: '/club', wishes: '/wishes' };
    assert.deepEqual(communityTabs(urls, {}).map(t => t.key), ['activity', 'wishes', 'events', 'news']);
    assert.deepEqual(communityTabs(urls, { communityWishes: false, communityEvents: false }).map(t => t.key), ['activity', 'news']);
    assert.deepEqual(communityTabs({ club: '/club' }, {}).map(t => t.key), ['activity', 'events', 'news']);
    assert.deepEqual(communityTabs({}, {}), []);
});
test('news only includes announcements and maintenance from the authorized feed', () => {
    const rows = ['post', 'message', 'wish_new', 'maintenance', 'new_titles'].map(kind => ({ kind }));
    assert.deepEqual(communityEntries(rows, 'news').map(r => r.kind), ['message', 'maintenance']);
    assert.deepEqual(communityEntries(rows, 'activity'), rows);
});
