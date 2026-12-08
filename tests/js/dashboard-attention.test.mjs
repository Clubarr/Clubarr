import assert from 'node:assert/strict';
import test from 'node:test';
import { attentionSummary, filterAttention, attentionLink } from '../../resources/js/support/dashboardAttention.js';
import DashboardAttention from '../../resources/js/components/admin/DashboardAttention.vue';
import { render } from './stubs.mjs';

const rows = [
    { level: 'task', title: 'Review invitation', detail: 'New member', url: '/admin/invitations', action: 'Review' },
    { level: 'critical', title: 'Queue stopped', detail: 'Jobs waiting', url: '/admin/jobs' },
    { level: 'warning', title: 'Membership ending', detail: 'Review access', url: '/admin/users' },
    { level: 'info', title: 'New version', detail: 'Release notes', url: 'https://github.com/example/releases' },
];

test('attention counts all rows and orders critical before warning, task and info', () => {
    assert.deepEqual(attentionSummary(rows), { total: 4, actionable: 3, critical: 1, warning: 1, task: 1, info: 1, other: 0 });
    assert.deepEqual(filterAttention(rows).map(row => row.level), ['critical', 'warning', 'task', 'info']);
    assert.equal(rows[0].level, 'task');
});
test('filters search title and detail without changing global totals', () => {
    assert.deepEqual(filterAttention(rows, 'all', ' WAITING ').map(row => row.title), ['Queue stopped']);
    assert.deepEqual(filterAttention(rows, 'task', 'new member').map(row => row.title), ['Review invitation']);
    assert.deepEqual(filterAttention(rows, 'warning', 'no match'), []);
});
test('only safe navigation is allowed, never script or credential URLs', () => {
    const base = 'https://club.example/admin';
    assert.deepEqual(attentionLink('/admin/jobs', base), { href: '/admin/jobs', external: false });
    assert.deepEqual(attentionLink('https://club.example/admin/users', base), { href: 'https://club.example/admin/users', external: false });
    assert.deepEqual(attentionLink('https://github.com/example/releases', base), { href: 'https://github.com/example/releases', external: true });
    for (const url of ['javascript:alert(1)', '//evil.example', 'https://user:pass@evil.example', 'http://evil.example', '/\\evil.example', 'data:text/html,test', null]) assert.equal(attentionLink(url, base), null);
});
test('empty and unavailable attention are not conflated', async () => {
    assert.match(await render(DashboardAttention, { rows: [] }), /All clear/);
    const unavailable = await render(DashboardAttention, { rows: null });
    assert.match(unavailable, /Attention data unavailable/);
    assert.doesNotMatch(unavailable, /All clear/);
});
test('attention panel presents search, filters and safe navigation, not direct mutations', async () => {
    const html = await render(DashboardAttention, { rows: [...rows, { level: 'info', title: 'Unsafe', url: 'javascript:alert(1)' }] });
    assert.match(html, /aria-label="Search attention items"/);
    assert.match(html, /Critical/);
    assert.match(html, /href="\/admin\/jobs"/);
    assert.match(html, /target="_blank"/);
    assert.doesNotMatch(html, /href="javascript:|method="post"/);
});
