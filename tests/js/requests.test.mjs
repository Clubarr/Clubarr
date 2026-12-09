import assert from 'node:assert/strict';
import test from 'node:test';
import MyRequests from '../../resources/js/components/member/requests/MyRequests.vue';
import QuotaSummary from '../../resources/js/components/member/requests/QuotaSummary.vue';
import TitleDetail from '../../resources/js/components/member/requests/TitleDetail.vue';
import TitleFacts from '../../resources/js/components/member/requests/TitleFacts.vue';
import { setTranslations } from '../../resources/js/support/i18n.js';
import { catalogueAction, requestState, requestable } from '../../resources/js/support/requestAvailability.js';
import { countRequests, filterRequests } from '../../resources/js/support/requestFilters.js';
import { render } from './stubs.mjs';

setTranslations({}, 'en');

const detail = (status, extra = {}) => ({
    type: 'movie', id: 603, name: 'The Matrix', year: 1999, runtime: 136, genres: ['Action', 'Science Fiction'], overview: 'A hacker wakes up.',
    poster: '/tmdb/abcde.jpg', status, requested_by_me: false, ...extra,
});
const base = { canSubmit: true, remaining: 3, direct: false, watchLinks: [] };

test('title details show poster, facts and overview', async () => {
    const html = await render(TitleFacts, { ...base, detail: detail('requestable') });
    assert.match(html, /loading="lazy"/);
    assert.match(html, /width="120"/);
    assert.match(html, /height="180"/);
    assert.match(html, /Film · 1999 · 136 min/);
    assert.match(html, /Action · Science Fiction/);
    assert.match(html, /A hacker wakes up\./);
    assert.doesNotMatch(html, /v-html/);
});

test('an available title says so and links to watch it', async () => {
    const html = await render(TitleFacts, { ...base, detail: detail('available'), watchLinks: [{ id: 2, name: 'Home', watch: 'https://jf.example/web' }] });
    assert.match(html, /On the server/);
    assert.match(html, /href="https:\/\/jf\.example\/web"/);
    assert.match(html, /rel="noopener noreferrer"/);
    assert.match(html, /Watch on Home/);
    assert.doesNotMatch(html, /Request</);
    // Without a link there is nothing to open, and no request either.
    assert.doesNotMatch(await render(TitleFacts, { ...base, detail: detail('available') }), /<a /);
});

test('a requested title says whose request it is', async () => {
    const mine = await render(TitleFacts, { ...base, detail: detail('requested', { requested_by_me: true }) });
    assert.match(mine, /You have asked for this title/);
    const other = await render(TitleFacts, { ...base, detail: detail('requested') });
    assert.match(other, /Someone in the club has asked/);
    assert.doesNotMatch(other + mine, /<button/);
});

test('a requestable title offers the request, unless the member cannot send one', async () => {
    assert.match(await render(TitleFacts, { ...base, detail: detail('requestable') }), /<button[^>]*type="button"[^>]*>[\s\S]*Request<\/button>/);
    assert.match(await render(TitleFacts, { ...base, direct: true, detail: detail('requestable', { type: 'tv' }) }), /Choose missing episodes/);
    // Over quota: an explanation instead of a button.
    const over = await render(TitleFacts, { ...base, remaining: 0, detail: detail('requestable') });
    assert.match(over, /no requests left this week/);
    assert.doesNotMatch(over, /<button/);
    // Unlimited (null) never counts as used up.
    assert.match(await render(TitleFacts, { ...base, remaining: null, detail: detail('requestable') }), /<button/);
    const inactive = await render(TitleFacts, { ...base, canSubmit: false, detail: detail('requestable') });
    assert.match(inactive, /Activate your media access/);
    assert.doesNotMatch(inactive, /<button/);
});

test('an unavailable title cannot be requested', async () => {
    const html = await render(TitleFacts, { ...base, detail: detail('unavailable') });
    assert.match(html, /Cannot be requested right now/);
    assert.doesNotMatch(html, /<button/);
});

test('loading shows a busy placeholder and a failure a safe message with a retry', async () => {
    const loading = await render(TitleFacts, { ...base, loading: true });
    assert.match(loading, /aria-busy="true"/);
    assert.match(loading, /aria-live="polite"/);
    const failed = await render(TitleFacts, { ...base, error: 'Could not load the details. Try again in a moment.' });
    assert.match(failed, /role="alert"/);
    assert.match(failed, /Could not load the details/);
    assert.match(failed, /Try again/);
});

test('the title dialog is labelled and starts closed', async () => {
    const html = await render(TitleDetail, { title: null });
    assert.match(html, /<dialog[^>]*class="mx-dialog"/);
    assert.match(html, /aria-labelledby=/);
    assert.doesNotMatch(html, /<dialog[^>]* open/);
});

const history = [
    { key: 'a', title: 'Arrival', type: 'movie', status: 'queued', server: 'Films' },
    { key: 'b', title: 'Dark', type: 'tv', status: 'processing', server: 'Series', season: 1 },
    { key: 'c', title: 'Heat', type: 'movie', status: 'available', server: 'Films' },
    { key: 'd', title: 'Her', type: 'movie', status: 'declined', server: 'Films' },
    { key: 'e', title: 'Lost', type: 'tv', status: 'cancelled', server: 'Series' },
    { key: 'f', title: 'Dune', type: 'movie', status: 'pending', server: 'Seerr' },
];

test('requests are filtered by type and status and counted', () => {
    assert.deepEqual(filterRequests(history, 'tv').map(entry => entry.key), ['b', 'e']);
    assert.deepEqual(filterRequests(history, 'all', 'waiting').map(entry => entry.key), ['a', 'f']);
    assert.deepEqual(filterRequests(history, 'movie', 'ready').map(entry => entry.key), ['c']);
    assert.deepEqual(filterRequests(history, 'tv', 'declined'), []);
    assert.equal(filterRequests(undefined).length, 0);
    const counts = countRequests(history);
    assert.deepEqual(counts.types, { all: 6, movie: 4, tv: 2 });
    // Closed ones (cancelled) only show under All.
    assert.deepEqual(counts.statuses, { all: 6, waiting: 2, processing: 1, ready: 1, declined: 1 });
    assert.deepEqual(countRequests(history, 'tv').statuses, { all: 2, waiting: 0, processing: 1, ready: 0, declined: 0 });
});

test('my requests list everything with counts, and an empty filter says so', async () => {
    const all = await render(MyRequests, { history });
    assert.match(all, /<h2 id="history-heading" tabindex="-1"[^>]*>My requests/);
    assert.equal((all.match(/<h3[ >]/g) ?? []).length, 6);
    assert.match(all, /aria-pressed="true"[^>]*>\s*All types <span class="count"[^>]*>6<\/span>/);
    assert.match(all, /aria-pressed="true"[^>]*>\s*All statuses <span class="count"[^>]*>6<\/span>/);
    assert.match(all, /Films <span class="count"[^>]*>4<\/span>/);
    assert.match(all, /Series <span class="count"[^>]*>2<\/span>/);
    const series = await render(MyRequests, { history, initialType: 'tv' });
    assert.equal((series.match(/<h3[ >]/g) ?? []).length, 2);
    assert.doesNotMatch(series, /Arrival/);
    const none = await render(MyRequests, { history, initialType: 'tv', initialStatus: 'ready' });
    assert.match(none, /No requests match these filters/);
    assert.match(none, /Show all requests/);
    assert.doesNotMatch(none, /<h3[ >]/);
});

test('my requests: nothing yet, loading and failing', async () => {
    assert.match(await render(MyRequests, { history: [] }), /Your submitted requests will appear here/);
    assert.match(await render(MyRequests, { history: [], server: '7' }), /No requests for this server/);
    assert.match(await render(MyRequests, { loading: true }), /aria-busy="true"/);
    const failed = await render(MyRequests, { error: 'Could not load your request history. (HTTP 500)' });
    assert.match(failed, /role="alert"/);
    assert.match(failed, /Retry history/);
});

test('a request opens its details only when it knows its title', async () => {
    const html = await render(MyRequests, { history: [{ ...history[0], tmdb: 10 }, history[1]] });
    assert.equal((html.match(/Details for/g) ?? []).length, 1);
});

test('the quota says used and left, and unlimited is never shown as zero', async () => {
    const limited = await render(QuotaSummary, { remaining: 2, limit: 5 });
    assert.match(limited, /2 requests left this week/);
    assert.match(limited, /3 of 5 used/);
    assert.match(limited, /role="meter"/);
    assert.match(await render(QuotaSummary, { remaining: 1, limit: 5 }), /1 request left this week/);
    assert.match(await render(QuotaSummary, { remaining: 0, limit: 5 }), /No requests left this week/);
    const unlimited = await render(QuotaSummary, { remaining: null, limit: null });
    assert.match(unlimited, /No weekly limit/);
    assert.doesNotMatch(unlimited, /\b0\b|role="meter"/);
    assert.match(await render(QuotaSummary, { remaining: 2, limit: 5, resetsAt: 'Monday' }), /Resets Monday/);
});

test('catalogue titles keep their request rules', () => {
    const ctx = { direct: true, playback: { 1: [{ id: 1, name: 'Home', watch: '/w' }] }, checked: {} };
    const movie = { type: 'movie', tmdb: 1, state: 'none' };
    assert.equal(requestable(movie, ctx), false);
    assert.equal(requestState(movie, ctx), '');
    assert.equal(requestable({ type: 'tv', tmdb: 2, state: 'partial' }, ctx), true);
    assert.equal(requestable({ type: 'tv', tmdb: 2, state: 'partial' }, { ...ctx, direct: false }), false);
    assert.equal(requestState({ type: 'tv', tmdb: 2, state: 'queued' }, ctx), 'Already requested · in progress');
    assert.equal(requestState({ type: 'movie', tmdb: 3, state: 'requested' }, { direct: false }), 'Already requested');
    // A fresh availability check wins over what the search said.
    assert.equal(requestable({ type: 'tv', tmdb: 4, state: 'none' }, { direct: true, checked: { 'tv-4': { state: 'playable' } } }), false);
});

test('my requests: when the request service does not answer, saved requests show without a status', async () => {
    const html = await render(MyRequests, { history: [
        { key: 'saved-1', type: 'movie', tmdb: 603, title: 'The Matrix', date: '2026-12-01T10:00:00+00:00', status: 'unknown', server: 'Seerr', stale: true },
    ] });
    assert.match(html, /The request service is not answering/);
    assert.match(html, /The Matrix/);
    assert.match(html, /Status unavailable/);
    assert.match(html, /Retry history/);
    assert.doesNotMatch(html, /Your submitted requests will appear here/);
});

test('my requests: stale rows hide the status filter and ignore a chosen status', async () => {
    const html = await render(MyRequests, { initialStatus: 'ready', history: [
        { key: 'saved-1', type: 'movie', tmdb: 603, title: 'The Matrix', date: '2026-12-01T10:00:00+00:00', status: 'unknown', server: 'Seerr', stale: true },
    ] });
    assert.doesNotMatch(html, /Filter by status/);
    assert.match(html, /<h3[^>]*>[^<]*The Matrix/);
});

test('title details: partly available shows its own status and watch links, no request button', async () => {
    const html = await render(TitleFacts, { detail: detail('partial'), canSubmit: true, remaining: 2,
        watchLinks: [{ id: 1, name: 'Home', watch: 'https://watch.example/1' }] });
    assert.match(html, /Partly available/);
    assert.match(html, /Watch on Home/);
    assert.doesNotMatch(html, />\s*Request\s*</);
});

test('request history displays the supplied poster and falls back without one', async () => {
    const html = await render(MyRequests, { history: [{ ...history[0], poster: '/tmdb/arrival.jpg' }, history[1]] });
    assert.match(html, /src="\/tmdb\/arrival.jpg"/);
    assert.match(html, /mx-poster-fallback/);
});

test('historical titles use details only when their identifier namespace matches the active catalogue', () => {
    const seerr = { enabled: true, direct: false };
    const sonarr = { enabled: true, direct: true, types: ['movie', 'tv'], type: 'tv' };
    const tvdb = { type: 'tv', tmdb: 42, idKind: 'tvdb', title: 'TVDB series' };
    const tmdb = { type: 'tv', tmdb: 42, idKind: 'tmdb', title: 'TMDB series' };
    assert.equal(catalogueAction(tvdb, seerr), 'search');
    assert.equal(catalogueAction(tmdb, sonarr), 'search');
    assert.equal(catalogueAction(tvdb, sonarr), 'details');
    assert.equal(catalogueAction(tmdb, seerr), 'details');
    assert.equal(catalogueAction({ ...tmdb, idKind: undefined }, seerr), 'search');
    assert.equal(catalogueAction({ type: 'movie', tmdb: 42, idKind: 'tmdb', title: 'Movie' }, seerr), 'details');
    assert.equal(catalogueAction(tvdb, { ...sonarr, type: 'movie' }), 'search');
    assert.equal(catalogueAction(tvdb, { ...sonarr, types: ['movie'] }), 'none');
    assert.equal(catalogueAction(tvdb, { ...seerr, enabled: false }), 'none');
});

test('history offers a catalogue search instead of incorrect series details after a provider change', async () => {
    const entry = { ...history[1], tmdb: 42, idKind: 'tvdb', title: 'TVDB series' };
    const html = await render(MyRequests, { history: [entry], catalogueContext: { enabled: true, direct: false }, searchLink: () => '/requests?search=TVDB+series' });
    assert.match(html, /href="\/requests\?search=TVDB\+series"/);
    assert.doesNotMatch(html, /Details for/);
    const inactive = await render(MyRequests, { history: [entry], catalogueContext: { enabled: false, direct: false } });
    assert.doesNotMatch(inactive, /Details for|Search catalogue/);
});
