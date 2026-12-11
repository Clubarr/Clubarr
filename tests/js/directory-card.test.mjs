import assert from 'node:assert/strict';
import test from 'node:test';
import DirectoryCard from '../../resources/js/components/admin/DirectoryCard.vue';
import { render } from './stubs.mjs';

const record = {
    id: 1, name: 'Example Member', detail: 'member@example.test',
    state: 'Enabled', good: true, isAdmin: false,
    servers: ['Plex', 'Silo', 'Jellyfin'], groups: ['Test group'],
    ends: '2027-01-01', manage: '/admin/users/1/account',
    requests: { state: 'ready', limit: 10, remaining: 9 },
};

test('mobile directory card keeps identity, status, quota and action accessible', async () => {
    const html = await render(DirectoryCard, { record, stateLabel: 'Status', showRequests: true, bulk: true, selected: true, showExpiry: true });
    assert.match(html, /Example Member/);
    assert.match(html, /member@example.test/);
    assert.match(html, /Plex, Silo, Jellyfin/);
    assert.match(html, /Test group/);
    assert.match(html, /Enabled/);
    assert.match(html, /9 of 10 left/);
    assert.match(html, /2027-01-01/);
    const request = html.match(/<a[^>]*request-summary[^>]*>[\s\S]*?<\/a>/)?.[0] ?? '';
    assert.doesNotMatch(request, /aria-label=/);
    assert.match(request, /Ready[\s\S]*9 of 10 left[\s\S]*Request access for Example Member/);
    assert.match(html, /#request-access/);
    assert.match(html, /aria-label="Select Example Member"/);
    assert.match(html, /Manage Example Member/);
});

test('administrator is never selectable and hidden request data is not rendered', async () => {
    const html = await render(DirectoryCard, { record: { ...record, isAdmin: true }, stateLabel: 'Status', bulk: true, showRequests: false });
    assert.match(html, /Administrator/);
    assert.doesNotMatch(html, /type="checkbox"|#request-access|9 of 10 left/);
});
