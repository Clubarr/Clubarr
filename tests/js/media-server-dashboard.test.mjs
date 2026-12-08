import assert from 'node:assert/strict';
import test from 'node:test';
import ServerDashboardContent from '../../resources/js/components/admin/ServerDashboardContent.vue';
import { render } from './stubs.mjs';

const server = {
    id: 1, name: 'Silo', type: 'silo', provider: 'Silo', status: 'unchecked',
    capacity: null, occupied: 0, active: 0, pending: 0, disabled: 0, held: 0,
    full: false, libraries: 0, responseMs: null, checkedAt: null, syncedAt: null,
    streams: null, activityState: 'unsupported', manage: '/dashboard',
};
const base = { server, libraries: [], capabilities: ['Invite by claim link'], links: { settings: '/connection' }, health: null, activity: null };

test('server dashboard does not present unavailable playback or health as zero', async () => {
    const html = await render(ServerDashboardContent, base);
    assert.match(html, /Awaiting check/);
    assert.match(html, /Not supported/);
    assert.match(html, /Invite by claim link/);
    assert.doesNotMatch(html, /7-day uptime|>Health<|>0 active streams/);
});

test('server dashboard preserves settings access and hides restricted activity', async () => {
    const html = await render(ServerDashboardContent, { ...base, server: { ...server, activityState: 'restricted' } });
    assert.match(html, /href="\/connection"/);
    assert.match(html, /Connection settings/);
    assert.doesNotMatch(html, /Active streams|>Activity</);
});

test('missing history has an empty state instead of fabricated uptime', async () => {
    const html = await render(ServerDashboardContent, { ...base, health: { uptime: { '24h': null, '7d': null, '30d': null }, samples: 0, latency: [], failures: [] } });
    assert.match(html, /7-day uptime/);
    assert.match(html, /No health samples/);
    assert.doesNotMatch(html, /100%/);
});
