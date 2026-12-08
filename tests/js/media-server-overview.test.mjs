import assert from 'node:assert/strict';
import test from 'node:test';
import MediaServerCard from '../../resources/js/components/admin/MediaServerCard.vue';
import { render } from './stubs.mjs';

const server = {
    id: 1, name: 'Silo cinema', type: 'silo', provider: 'Silo', status: 'online',
    capacity: 3, occupied: 4, active: 2, pending: 1, disabled: 1, held: 1, full: true,
    libraries: 5, responseMs: 17, checkedAt: null, syncedAt: null, streams: null,
    activityState: 'unsupported', manage: '/admin/media-servers/1/edit',
};

test('capacity includes holds and never overflows the progress bar', async () => {
    const html = await render(MediaServerCard, { server });
    assert.match(html, /4 \/ 3/);
    assert.match(html, /100%/);
    assert.match(html, /Reserved/);
    assert.match(html, /Full/);
    assert.match(html, /Not supported/);
    assert.doesNotMatch(html, /0 active streams/);
});

test('unlimited capacity and unknown activity are not treated as full or zero', async () => {
    const html = await render(MediaServerCard, { server: { ...server, capacity: null, full: false, status: 'stale', activityState: 'stale', responseMs: null } });
    assert.match(html, /Unlimited/);
    assert.match(html, /Stale observation/);
    assert.match(html, /Outdated/);
    assert.doesNotMatch(html, /role="progressbar"|>Full</);
});

test('restricted activity is not displayed at all', async () => {
    const html = await render(MediaServerCard, { server: { ...server, activityState: 'restricted', streams: null } });
    assert.doesNotMatch(html, /Active streams|Not supported/);
});
