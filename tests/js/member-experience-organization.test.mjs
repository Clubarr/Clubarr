import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import MemberLayout from '../../resources/js/components/member/MemberLayout.vue';
import MemberHome from '../../resources/js/pages/MemberHome.vue';
import { render } from './stubs.mjs';
import { setTranslations } from '../../resources/js/support/i18n.js';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const urls = { home: '/', requests: '/requests', find: '/find', access: '/my-access', club: '/club', help: '/help', join: '/join', account: '/profile', stats: '/my-stats', logout: '/logout' };
const base = { site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls };
test('secondary navigation is reachable in the mobile account menu without a page-wide strip', async () => {
    setTranslations({}, 'en');
    for (const current of ['home', 'requests', 'access', 'club', 'help', 'find', 'stats']) {
        const html = await render(MemberLayout, { ...base, title: current, current, badges: {} });
        assert.doesNotMatch(html, /class="mx-secondary-nav"/);
        const menu = html.match(/id="mx-account-menu"[\s\S]*?<\/form>/)[0];
        assert.match(menu, /href="\/find"/);
        assert.match(menu, /href="\/my-stats"/);
    }
});
test('empty home has one contextual access-management action and keeps invitation entry', async () => {
    const html = await render(MemberHome, { ...base, current: 'home', accounts: [], membership: { state: 'none', servers: 0 }, warnings: [], announcements: [], maintenance: [], resume: null, stats: null });
    assert.doesNotMatch(html, /class="portal-hero-actions"/);
    assert.match(html, /href="\/my-access"[^>]*>Manage access<\/a>/);
    assert.match(html, /href="\/join"[^>]*>Enter invitation code<\/a>/);
});
test('access page no longer renders the club activity feed or inactive request allowance', () => {
    const access = source('resources/js/pages/MemberAccess.vue');
    assert.doesNotMatch(access, /<AccessHighlights|<AnnouncementBanner/);
    assert.match(access, /v-if="hasActiveAccess && summary.requests !== null"/);
});
test('Discover uses a member-facing access notice and a separate administrator disclosure', () => {
    const view = source('resources/js/pages/MemberRequests.vue');
    assert.match(view, /class="discover-access-notice"/);
    assert.match(view, /<details[^>]*class="[^"]*\bdiscover-admin\b[^"]*"/);
    assert.doesNotMatch(view, /<RequestAccess v-if="requestAccess"/);
});

test('member shell uses one desktop sidebar and mobile menu breakpoint', () => {
    const css = source('resources/theme/member.css');
    assert.match(css, /@media \(min-width: 1181px\)\s*\{[^}]*\.mx:has\(> \.mx-bar\)\s*\{/);
    assert.match(css, /@media \(max-width: 1180px\)\s*\{\s*\.mx-menu-mobile-link\s*\{\s*display: flex/);
});
