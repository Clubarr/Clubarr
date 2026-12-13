import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import MemberHome from '../../resources/js/pages/MemberHome.vue';
import { render } from './stubs.mjs';
import { setTranslations } from '../../resources/js/support/i18n.js';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('help provides one compose action and compact accessible refresh', () => {
    const view = source('resources/js/pages/MemberHelp.vue');
    assert.equal((view.match(/@click="writing = true"/g) ?? []).length, 1);
    assert.match(view, /:aria-label="t\('Refresh conversations'\)"/);
    assert.match(view, /\{\{ t\('Refresh'\) \}\}/);
    assert.match(view, /<MxEmpty v-if="!tickets.length" compact/);
});

test('dashboard avoids the duplicate quick access shortcut and keeps access management', async () => {
    setTranslations({}, 'en');
    const urls = { home: '/', requests: '/requests', find: '/find', access: '/my-access', club: '/club', help: '/help', join: '/join', account: '/profile', stats: '/my-stats', logout: '/logout', locale: '/profile/locale' };
    const html = await render(MemberHome, { site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls, current: 'home', accounts: [], membership: { state: 'none', servers: 0 }, warnings: [], announcements: [], maintenance: [], resume: null, stats: null });
    const quick = html.match(/<nav class="home-actions"[^>]*>[\s\S]*?<\/nav>/)?.[0] ?? '';
    assert.ok(quick);
    assert.doesNotMatch(quick, /href="\/my-access"/);
    assert.match(quick, /href="\/my-stats"/);
    assert.match(html, /href="\/my-access"[^>]*>Manage access<\/a>/);
    assert.match(html, /href="\/join"[^>]*>Enter invitation code<\/a>/);
});

test('compact text actions share the minimum touch height and headings have breathing room', () => {
    const css = source('public/css/portal-chrome.css');
    assert.match(css, /\.mx-btn-small\s*\{[^}]*min-height:\s*max\(2\.75rem, var\(--mx-button-height\)\)/);
    const member = source('resources/theme/member.css');
    assert.match(member, /\.mx-head-text h1\s*\{[^}]*margin:\s*0/);
    assert.match(member, /\.mx-main :where\(\[id\], :focus-visible\)\s*\{[^}]*scroll-margin-block-start:/);
});
