import assert from 'node:assert/strict';
import test from 'node:test';
import { requestDraft, sameRequestDraft } from '../../resources/js/support/requestBuilder.js';

const title = { type: 'tv', tmdb: 42, idKind: 'tvdb', title: 'Series' };
const base = { title, direct: true, target: 7, season: 2, episodes: [1, 3], quote: { seasons: [{ number: 2, cost: 3, episodes: [1, 2, 3] }] }, remaining: 3, canSubmit: true, email: false };

test('direct review contains only selected missing episodes and exact quota', () => {
    const draft = requestDraft(base);
    assert.deepEqual(draft.episodes, [1, 3]);
    assert.equal(draft.cost, 2);
    assert.equal(draft.remainingAfter, 1);
    assert.equal(draft.target, 7);
    for (const episodes of [[], [4], [1, 1], [0], ['1']]) assert.equal(requestDraft({ ...base, episodes }), null);
    assert.equal(requestDraft({ ...base, remaining: 1 }), null);
    assert.equal(requestDraft({ ...base, canSubmit: false }), null);
    assert.equal(requestDraft({ ...base, season: 5 }), null);
});

test('review is invalidated by destination, quota, notification or selection changes', () => {
    const draft = requestDraft(base);
    assert.ok(sameRequestDraft(draft, requestDraft({ ...base, episodes: [3, 1] })));
    for (const change of [{ target: 8 }, { remaining: 4 }, { email: true }, { episodes: [1] }, { title: { ...title, tmdb: 43 } }]) {
        assert.equal(sameRequestDraft(draft, requestDraft({ ...base, ...change })), false);
    }
    assert.equal(sameRequestDraft(null, null), false);
});

test('film quote and Seerr whole series retain existing cost and catalogue semantics', () => {
    const movie = requestDraft({ ...base, title: { type: 'movie', tmdb: 42, idKind: 'tmdb' }, season: 0, quote: { seasons: [{ number: 0, cost: 1, episodes: [0] }] }, remaining: null });
    assert.equal(movie.cost, 1);
    assert.equal(movie.remainingAfter, null);
    assert.equal(movie.episodes, null);
    const seerr = requestDraft({ ...base, title: { ...title, idKind: 'tmdb' }, direct: false, target: 0, quote: null });
    assert.equal(seerr.cost, 1);
    assert.equal(seerr.season, null);
    assert.equal(seerr.episodes, null);
    assert.equal(requestDraft({ ...base, direct: false, target: 0 }), null);
    assert.equal(requestDraft({ ...base, quote: null }), null);
});
