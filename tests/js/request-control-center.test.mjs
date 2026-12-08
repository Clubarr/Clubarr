import assert from 'node:assert/strict';
import test from 'node:test';
import RequestSummaryCard from '../../resources/js/components/admin/RequestSummaryCard.vue';
import { render } from './stubs.mjs';

const entry = { id: 1, title: 'Film', type: 'movie', source: 'seerr', status: 'seerr', member: null, server: null, origin: 'member', season: null, episodes: 0, cost: 1, refunded: 0, ready: false, attention: false, createdAt: '2026-01-01T10:00:00Z' };

test('Seerr submission is not presented as approved or playable', async () => {
    const html = await render(RequestSummaryCard, { entry });
    assert.match(html, /Sent to Seerr/);
    assert.doesNotMatch(html, /Playback confirmed|Imported by Arr|Approved/);
    assert.doesNotMatch(html, /Member: /);
});
test('imported and playable are distinct, with season and refund details', async () => {
    const imported = { ...entry, source: 'sonarr', type: 'tv', season: 2, episodes: 4, status: 'available', refunded: 1, member: 'Member A', server: 'Cinema' };
    const html = await render(RequestSummaryCard, { entry: imported });
    assert.match(html, /Imported by Arr/);
    assert.match(html, /Season 2/);
    assert.match(html, /4 episodes/);
    assert.match(html, /1 refunded/);
    assert.doesNotMatch(html, /Playback confirmed/);
    const ready = await render(RequestSummaryCard, { entry: { ...imported, ready: true } });
    assert.match(ready, /Playback confirmed/);
});
