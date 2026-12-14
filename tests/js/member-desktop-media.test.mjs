import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { render } from './stubs.mjs';
import { setTranslations } from '../../resources/js/support/i18n.js';
import MemberLibrary from '../../resources/js/pages/MemberLibrary.vue';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('library provides direct server access even before the first search', async () => {
    setTranslations({}, 'en');
    const html = await render(MemberLibrary, { site: { name: 'Kino' }, viewer: { name: 'Anna' }, current: 'find', urls: { home: '/', find: '/find', access: '/my-access', logout: '/logout' }, query: '', canSearch: true, directServers: [{ id: 1, name: 'Silo', watch: 'https://media.example/' }], browse: { fresh: [], resume: [] } });
    assert.match(html, /href="https:\/\/media\.example\/"/);
    assert.match(html, /Open Silo/);
});
test('desktop dashboard quick actions cannot stretch one of three buttons across the entire row', () => {
    const css = source('resources/theme/pages/MemberHome.css');
    assert.doesNotMatch(css, /\.home-action:last-child:nth-child\(3\)/);
    assert.match(css, /\.home-actions[^}]*grid-template-columns:/);
});
test('statistics uses shared theme buttons and does not chart nonexistent watch time', () => {
    const view = source('resources/js/pages/MemberStats.vue');
    assert.match(view, /class="mx-btn mx-btn-small"[^>]*:aria-pressed="range === 'month'"/);
    assert.match(view, /v-if="hasWatchTime"[^>]*class="mx-card stats-chart"/);
    assert.match(view, /No watch time reported for this period/);
});
test('help only uses a split layout when there are guides', () => {
    const view = source('resources/js/pages/MemberHelp.vue');
    assert.match(view, /:class="\{ 'mx-split': guides.length \}"/);
});
