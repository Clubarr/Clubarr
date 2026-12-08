import assert from 'node:assert/strict';
import test from 'node:test';
import { discoverTitles, discoverKey } from '../../resources/js/support/discover.js';

const movie = { type: 'movie', idKind: 'tmdb', tmdb: 7, title: 'Film' };
const tv = { type: 'tv', idKind: 'tvdb', tmdb: 7, title: 'Series' };
const external = { ...tv, idKind: 'tmdb' };

test('discover filters preserve provider order and never merge distinct catalog identities', () => {
    const items = [movie, tv, external, { ...movie }];
    assert.deepEqual(discoverTitles(items, 'all'), [movie, tv, external]);
    assert.deepEqual(discoverTitles(items, 'tv'), [tv, external]);
    assert.deepEqual(discoverTitles(items, 'movie'), [movie]);
    assert.notEqual(discoverKey(tv), discoverKey(external));
});

test('missing data and empty filters never invent catalogue entries', () => {
    assert.deepEqual(discoverTitles(undefined, 'all'), []);
    assert.deepEqual(discoverTitles([movie], 'tv'), []);
    assert.deepEqual(discoverTitles([movie], 'invalid'), [movie]);
});
