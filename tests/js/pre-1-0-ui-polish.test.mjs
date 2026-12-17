import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { integrationSections } from '../../resources/js/support/integrationStatus.js';
import MyRequests from '../../resources/js/components/member/requests/MyRequests.vue';
import SearchPanel from '../../resources/js/components/member/requests/SearchPanel.vue';
import { render } from './stubs.mjs';

const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('home shows all linked servers directly and filters belong to access management', () => {
    const home = source('resources/js/pages/MemberHome.vue');
    const access = source('resources/js/pages/MemberAccess.vue');
    assert.doesNotMatch(home, /v-model="serverQuery"/);
    assert.match(home, /v-for="account in accounts"/);
    assert.match(access, /v-model="serverQuery"/);
    assert.match(access, /v-for="account in shownServers"/);
});

test('integration sections preserve every existing shared card without merging credentials or scopes', () => {
    const rows = [
        { id: 'media:1', provider: 'plex' },
        { id: 'global:radarr', provider: 'radarr' },
        { id: 'arr:1', provider: 'radarr', shared_group: 'arr:1' },
        { id: 'arr:2', provider: 'radarr', shared_group: 'arr:1' },
        { id: 'global:tracearr', provider: 'tracearr' },
        { id: 'plugin:custom', provider: 'custom' },
    ];
    const sections = integrationSections(rows);
    assert.deepEqual(sections.map(s => s.id), ['media', 'requests', 'monitoring', 'other']);
    assert.deepEqual(sections.flatMap(s => s.cards.flatMap(card => card.members)), rows);
    assert.equal(sections[1].cards.length, 2);
    assert.deepEqual(integrationSections([]), []);
});

test('integration checkbox has a dedicated non-stretching control and count row', () => {
    const view = source('resources/js/components/admin/IntegrationOverview.vue');
    assert.match(view, /class="cx-check cx-integration-unused"/);
    assert.match(view, /class="cx-hint cx-integration-count"/);
    assert.match(source('resources/theme/components/admin/IntegrationOverview.css'), /input\[type=checkbox\].*width: auto/);
});

test('discover does not duplicate a popular title as a large featured card', () => {
    const view = source('resources/js/components/member/requests/DiscoverRails.vue');
    assert.doesNotMatch(view, /discover-feature/);
    assert.match(view, /:items="cards"/);
});

test('catalogue type selector and query are inside the same search form', async () => {
    const html = await render(SearchPanel, { search: '', type: 'movie', direct: true, contentTypes: ['movie', 'tv'] });
    assert.match(html, /<form[^>]*role="search"[\s\S]*<select[\s\S]*id="catalog-query"[\s\S]*<\/form>/);
});

test('compact request row retains watch and details actions', async () => {
    const html = await render(MyRequests, { history: [{ key: 'r1', title: 'Arrival', type: 'movie', status: 'available', server: 'Home', year: 2016, watch: 'https://example.test/watch', tmdb: 42, idKind: 'tmdb' }], catalogueContext: { enabled: true, direct: false } });
    assert.match(html, /entry-art/);
    assert.match(html, /Arrival/);
    assert.match(html, /https:\/\/example\.test\/watch/);
    assert.match(html, /entry-actions/);
});

test('statistics keep provider and Clubarr observations explicitly separated', () => {
    const view = source('resources/js/pages/MemberStats.vue');
    assert.match(view, /class="stats-source-grid"/);
    assert.match(view, /Seen by Clubarr/);
    assert.match(view, /data="numbers"/);
    assert.match(view, /data="stored"/);
});
