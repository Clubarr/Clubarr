import assert from 'node:assert/strict';
import test from 'node:test';
import DashboardOverview from '../../resources/js/components/admin/DashboardOverview.vue';
import { render } from './stubs.mjs';

test('overview distinguishes reported attention from system status and server observations', async () => {
    const html = await render(DashboardOverview, {
        name: 'Test Club',
        attention: [{ level: 'critical' }, { level: 'task' }, { level: 'info' }],
        health: { status: 'warn', checked_at: '2026-12-08T10:00:00Z' },
        servers: [{ status: 'ok' }, { status: 'warn' }, { status: 'off' }],
    });
    assert.match(html, /Test Club/);
    assert.match(html, /Needs attention/);
    assert.match(html, /1 critical/);
    assert.match(html, /1 task/);
    assert.match(html, /System health/);
    assert.match(html, /Warning/);
    assert.match(html, /1 of 3 healthy/);
    assert.match(html, /Recorded status/);
});

test('unavailable and loading observations are not presented as healthy or zero', async () => {
    const html = await render(DashboardOverview, { name: 'Test Club', health: null, servers: null });
    assert.match(html, /Loading attention/);
    assert.doesNotMatch(html, /System health|Media servers|All clear|Healthy|0 of 0/);
});

test('empty permitted attention is distinct from missing data', async () => {
    const html = await render(DashboardOverview, { name: 'Test Club', attention: [], health: null, servers: [] });
    assert.match(html, /No attention items/);
    assert.match(html, /No configured servers/);
    assert.doesNotMatch(html, /0 of 0 healthy/);
});

test('Danish overview distinguishes loading and empty cards', async () => {
    const { setTranslations } = await import('../../resources/js/support/i18n.js');
    const { readFile } = await import('node:fs/promises');
    setTranslations(JSON.parse(await readFile('lang/da.json', 'utf8')), 'da');
    try {
        const html = await render(DashboardOverview, { attention: [], servers: [] });
        assert.match(html, /Indlæser systemstatus/);
        assert.match(html, /Ingen servere konfigureret/);
    } finally {
        setTranslations({}, 'en');
    }
});

test('first-server shortcut replaces only its equivalent permitted quick action', async () => {
    const { dashboardShortcuts } = await import('../../resources/js/support/dashboardLayout.js');
    const actions = [{ url: '/servers/new' }, { url: '/members/new' }];
    assert.deepEqual(dashboardShortcuts(actions, '/servers/new'), [actions[1]]);
    assert.deepEqual(dashboardShortcuts(actions, null), actions);
    assert.deepEqual(dashboardShortcuts(undefined, '/servers/new'), []);
});
