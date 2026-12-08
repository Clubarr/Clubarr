import assert from 'node:assert/strict';
import test from 'node:test';
import { matchingRemoteUsers, toggleRemoteUser, importableSelection } from '../../resources/js/support/serverUsers.js';
import ServerLinkedUsers from '../../resources/js/components/admin/ServerLinkedUsers.vue';
import { render } from './stubs.mjs';

const rows = [{ id: 'a', name: 'Cinema', email: 'cinema@example.test' }, { id: 'b', name: 'Home', email: null }];
test('remote search ignores case and finds name or email', () => {
    assert.deepEqual(matchingRemoteUsers(rows, 'EXAMPLE').map(row => row.id), ['a']);
    assert.deepEqual(matchingRemoteUsers(rows, ' home ').map(row => row.id), ['b']);
});
test('selection never exceeds the server limit and ignores unavailable ids', () => {
    const selected = Array.from({ length: 100 }, (_, i) => String(i));
    assert.deepEqual(toggleRemoteUser(selected, 'extra'), selected);
    assert.equal(toggleRemoteUser(selected, '1').length, 99);
    assert.deepEqual(importableSelection(['a', 'unknown', 'a', 'b'], rows), ['a', 'b']);
});
test('restricted linked accounts do not display a misleading empty list', async () => {
    const html = await render(ServerLinkedUsers, { records: null });
    assert.match(html, /Member viewing permission required/);
    assert.doesNotMatch(html, /No matching accounts/);
});
test('linked account displays recorded status and a scoped manage link', async () => {
    const html = await render(ServerLinkedUsers, { records: { data: [{ id: 8, username: 'Cinema', member: 'Member', status: 'pending', access: 'pending', memberUrl: '/admin/users/1/account#server-account-8' }], last_page: 1 } });
    assert.match(html, /Pending/);
    assert.match(html, /#server-account-8/);
    assert.doesNotMatch(html, /claim_url/);
});
