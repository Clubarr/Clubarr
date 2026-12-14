import assert from 'node:assert/strict';
import test from 'node:test';
import CommunityTabs from '../../resources/js/components/member/CommunityTabs.vue';
import MemberHome from '../../resources/js/pages/MemberHome.vue';
import MemberLayout from '../../resources/js/components/member/MemberLayout.vue';
import MxEmpty from '../../resources/js/components/member/MxEmpty.vue';
import MxNotice from '../../resources/js/components/member/MxNotice.vue';
import MxPoster from '../../resources/js/components/member/MxPoster.vue';
import MxSkeleton from '../../resources/js/components/member/MxSkeleton.vue';
import MxStatus from '../../resources/js/components/member/MxStatus.vue';
import MxTabs from '../../resources/js/components/member/MxTabs.vue';
import MxTicket from '../../resources/js/components/member/MxTicket.vue';
import MxToggle from '../../resources/js/components/member/MxToggle.vue';
import ServerTile from '../../resources/js/components/member/ServerTile.vue';
import { requestStatus } from '../../resources/js/support/requestStatus.js';
import { setTranslations } from '../../resources/js/support/i18n.js';
import { render } from './stubs.mjs';

// The hrefs of the links marked as the current page, whatever the attribute order.
const currentLinks = html => [...html.matchAll(/<a\b[^>]*>/g)].map(m => m[0]).filter(tag => tag.includes('aria-current="page"')).map(tag => tag.match(/href="([^"]*)"/)[1]);

const urls = { home: '/', requests: '/requests', find: '/find', access: '/my-access', club: '/club', help: '/help', account: '/profile', stats: '/my-stats', logout: '/logout', locale: '/profile/locale' };

test('a member status always carries a word and an icon', async () => {
    setTranslations({}, 'en');
    const html = await render(MxStatus, { status: 'expired' });
    assert.match(html, /is-fail/);
    assert.match(html, /Expired/);
    assert.match(html, /<svg/);
    assert.match(await render(MxStatus, { status: 'nonsense' }), /Information/);
    assert.match(await render(MxStatus, { status: 'active', label: 'Watching' }), /Watching/);
});

test('statuses are translated', async () => {
    setTranslations({ 'Waiting for you': 'Venter på dig' }, 'da');
    assert.match(await render(MxStatus, { status: 'pending' }), /Venter på dig/);
    setTranslations({}, 'en');
});

test('a poster loads lazily with its size, and without an address shows the initial', async () => {
    const withImage = await render(MxPoster, { src: '/posters/abc', title: 'Arrival', width: 120 });
    assert.match(withImage, /loading="lazy"/);
    assert.match(withImage, /decoding="async"/);
    assert.match(withImage, /width="120"/);
    assert.match(withImage, /height="180"/);
    assert.match(withImage, /alt=""/);
    const without = await render(MxPoster, { title: '  the wire' });
    assert.doesNotMatch(without, /<img/);
    assert.match(without, />T</);
});

test('empty, notice and skeleton say what they are', async () => {
    assert.match(await render(MxEmpty, { title: 'No requests yet', body: 'Find a film to start.' }), /No requests yet[\s\S]*Find a film/);
    const failing = await render(MxNotice, { tone: 'fail', title: 'Seerr did not answer' });
    assert.match(failing, /role="alert"/);
    assert.match(failing, /is-fail/);
    assert.doesNotMatch(await render(MxNotice, { tone: 'info', title: 'Note' }), /role="alert"/);
    const busy = await render(MxSkeleton, { posters: 4 });
    assert.match(busy, /aria-busy="true"/);
    assert.match(busy, /Loading…/);
    assert.equal((busy.match(/mx-skel-poster/g) ?? []).length, 4);
});

test('the ticket shows its stub only with a value, and its tone', async () => {
    const html = await render(MxTicket, { title: 'Member until 4 March', stub: 12, stubLabel: 'days left', tone: 'warn' });
    assert.match(html, /<h2>Member until 4 March<\/h2>/);
    assert.match(html, /is-warn/);
    assert.match(html, /12[\s\S]*days left/);
    assert.doesNotMatch(await render(MxTicket, { title: 'No end date' }), /mx-ticket-stub/);
});

test('a toggle is a labelled switch', async () => {
    const html = await render(MxToggle, { modelValue: true, label: 'Email' });
    assert.match(html, /type="checkbox"/);
    assert.match(html, /role="switch"/);
    assert.match(html, /checked/);
    assert.match(html, /Email/);
});

test('tabs follow the ARIA pattern', async () => {
    const html = await render(MxTabs, { tabs: [{ key: 'profile', label: 'Profile' }, { key: 'security', label: 'Security' }], modelValue: 'security', label: 'Account' });
    assert.match(html, /role="tablist"/);
    assert.match(html, /aria-label="Account"/);
    assert.match(html, /id="tab-security"[^>]*aria-selected="true"[^>]*tabindex="0"|aria-selected="true"[^>]*aria-controls="panel-security"[^>]*tabindex="0"/);
    assert.match(html, /aria-selected="false"[^>]*aria-controls="panel-profile"[^>]*tabindex="-1"/);
});

test('the member layout has a skip link, labelled navigation and marks where you are', async () => {
    setTranslations({}, 'en');
    const html = await render(MemberLayout, { title: 'Requests', site: { name: 'Kino', version: '1.0' }, viewer: { name: 'Anna Berg', admin: false }, urls, current: 'requests', badges: { requests: 3, helpLink: '/help?ticket=4' } }, { default: () => 'page body' });
    assert.match(html, /class="mx-skip" href="#mx-content"/);
    assert.match(html, /<main id="mx-content"/);
    assert.match(html, /aria-label="Main navigation"/);
    // Discover is the requests page and is current; others are not.
    assert.deepEqual(currentLinks(html), ['/requests', '/requests']); // top bar and tab bar
    // The help link follows the unread conversation, and the count is announced.
    assert.match(html, /href="\/help\?ticket=4"/);
    assert.match(html, /New:[\s\S]*3/);
    assert.match(html, /AB/);
    assert.match(html, /page body/);
    // No admin link for members.
    assert.doesNotMatch(html, />Admin</);
});

test('a server tile offers the one next step for its status', async () => {
    const base = { id: 1, name: 'Home', type: 'Jellyfin', kind: 'jellyfin', username: 'anna', setup: '/my-access#server-1' };
    const active = await render(ServerTile, { account: { ...base, status: 'active', watch: 'https://jf.example/web' } });
    assert.match(active, /href="https:\/\/jf\.example\/web"[^>]*target="_blank"[^>]*rel="noopener noreferrer"|target="_blank"[^>]*href="https:\/\/jf\.example\/web"/);
    assert.match(active, /Watch now/);
    assert.match(active, /href="\/my-access#server-1"/);
    assert.match(active, /Signed in as anna/);
    const pending = await render(ServerTile, { account: { ...base, status: 'pending', watch: null } });
    assert.match(pending, /Finish setup/);
    assert.match(pending, /href="\/my-access#server-1"/);
    const plex = await render(ServerTile, { account: { ...base, kind: 'plex', status: 'pending', watch: null } });
    assert.match(plex, /Open Plex invitations/);
    const down = await render(ServerTile, { account: { ...base, status: 'unavailable', watch: null } });
    assert.match(down, /not available right now/);
    assert.match(down, /Unavailable/);
});

test('request statuses map to a look and translated words', () => {
    setTranslations({ 'On the server': 'På serveren' }, 'da');
    assert.deepEqual(requestStatus('available'), { status: 'ready', label: 'På serveren' });
    setTranslations({}, 'en');
    assert.deepEqual(requestStatus('declined'), { status: 'declined', label: 'Declined' });
    assert.deepEqual(requestStatus('something_new'), { status: 'info', label: 'something_new' });
});

test('the member layout is translated', async () => {
    setTranslations({ Home: 'Hjem', Discover: 'Opdag', 'Skip to content': 'Gå til indhold' }, 'da');
    const html = await render(MemberLayout, { title: 'Hjem', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls, current: 'home', badges: {} }, { default: () => '' });
    assert.match(html, /Hjem/);
    assert.match(html, /Opdag/);
    assert.match(html, /Gå til indhold/);
    setTranslations({}, 'en');
});

test('the member home offers playback shortcuts for all three watchable servers', async () => {
    const accounts = ['Plex', 'Silo', 'Jellyfin'].map((name, index) => ({
        id: index + 1, name, status: 'active', watch: 'https://media.example/' + index,
    }));
    const html = await render(MemberHome, {
        site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls, current: 'home',
        accounts, membership: { state: 'unlimited', servers: 3 }, warnings: [],
        announcements: [], maintenance: [], resume: null, stats: null,
    });
    assert.match(html, /href="#servers"/);
    for (const account of accounts) {
        const links = html.match(new RegExp('href="' + account.watch + '"', 'g')) ?? [];
        assert.equal(links.length, 1, account.name + ' must appear once in the server picker');
    }
});

test('library, community and statistics are in navigation rather than the profile menu', async () => {
    const links = { ...urls, wishes: '/wishes' };
    const html = await render(MemberLayout, { title: 'Library', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls: links, current: 'find', badges: {} });
    const mainNav = html.match(/<nav class="mx-nav"[^>]*>[\s\S]*?<\/nav>/)[0];
    const secondary = html.match(/<nav class="mx-secondary-nav"[^>]*>[\s\S]*?<\/nav>/)[0];
    const menu = html.match(/id="mx-account-menu"[\s\S]*?<\/form>/)[0];
    for (const href of ['/find', '/my-stats']) {
        assert.ok(mainNav.includes('href="' + href + '"'));
        assert.ok(secondary.includes('href="' + href + '"'));
        assert.ok(!menu.includes('href="' + href + '"'));
    }
    for (const nav of [mainNav, secondary, menu]) {
        assert.ok(!nav.includes('href="/wishes"'));
    }
    assert.ok(mainNav.includes('href="/club"'));
    assert.match(mainNav, /Community/);
    assert.deepEqual(currentLinks(html), ['/find', '/find']);
    assert.ok(menu.includes('href="/profile#settings"'));
    const wishesPage = await render(MemberLayout, { title: 'Community', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls: links, current: 'wishes', badges: {} });
    assert.ok(currentLinks(wishesPage).length > 0);
    assert.ok(currentLinks(wishesPage).every(href => href === '/club'));
    const tabs = await render(CommunityTabs, { urls: links, active: 'wishes' });
    assert.match(tabs, /href="\/wishes"/);
    assert.deepEqual(currentLinks(tabs), ['/wishes']);
    assert.doesNotMatch(await render(CommunityTabs, { urls: links, active: 'activity', portal: { communityWishes: false } }), /href="\/wishes"/);
});

test('disabled features do not add navigation links', async () => {
    const html = await render(MemberLayout, { title: 'Home', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls: { ...urls, requests: null, wishes: null, stats: null }, current: 'find', badges: {} });
    assert.doesNotMatch(html, /href="\/requests"|href="\/wishes"|href="\/my-stats"/);
    assert.deepEqual(currentLinks(html), ['/find', '/find']);
});

test('mobile tabs use short Danish labels while desktop keeps full navigation', async () => {
    setTranslations({ Access: 'Adgang', Club: 'Klub', Community: 'Fællesskab', 'My access': 'Min adgang' }, 'da');
    try {
        const html = await render(MemberLayout, { title: 'Hjem', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls, current: 'club', badges: {} });
        const [desktop, mobile] = html.split('<nav class="mx-tabbar"');
        assert.match(desktop, /Min adgang/);
        assert.match(desktop, /Fællesskab/);
        assert.match(mobile, />Adgang</);
        assert.match(mobile, />Klub</);
        assert.match(mobile, /aria-current="page"/);
    } finally {
        setTranslations({}, 'en');
    }
});
