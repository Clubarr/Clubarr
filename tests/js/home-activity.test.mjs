import assert from 'node:assert/strict';
import test from 'node:test';
import HomeRequest from '../../resources/js/components/member/HomeRequest.vue';
import HomeWatchStats from '../../resources/js/components/member/HomeWatchStats.vue';
import { render } from './stubs.mjs';

test('recent requests retain artwork, destination, status and playback links', async () => {
    const html = await render(HomeRequest, { entry: { title: 'Arrival', poster: '/posters/arrival', year: 2016, server: 'Silo', status: 'available', watch: 'https://silo.example/', watchLink: '/requests/watch/1', anchor: 'request-1' }, requestsUrl: '/requests' });
    assert.match(html, /src="\/posters\/arrival"/);
    assert.match(html, /2016/);
    assert.match(html, /Silo/);
    assert.match(html, /On the server/);
    assert.match(html, /href="\/requests\/watch\/1"/);
    assert.match(html, /href="\/requests#request-1"/);
});

test('queued requests show their status without a playback button', async () => {
    const html = await render(HomeRequest, { entry: { title: 'The Wire', season: 1, status: 'queued', server: 'Plex' }, requestsUrl: '/requests' });
    assert.match(html, /Season 1/);
    assert.doesNotMatch(html, /target="_blank"/);
    assert.match(html, /The Wire/);
});

test('watch statistics display minutes for short durations and hours plus minutes otherwise', async () => {
    const html = await render(HomeWatchStats, { stats: { hours30: 1.5, minutes30: 91, hours7: 0.1, minutes7: 7, plays30: 2, top: 'Arrival' } });
    assert.match(html, /1 h 31 min/);
    assert.match(html, /7 min/);
    assert.match(html, /Arrival/);
    const zero = await render(HomeWatchStats, { stats: { hours30: 0, minutes30: 0, hours7: 0, minutes7: 0, plays30: 0 } });
    assert.match(zero, /0 min/);
});
