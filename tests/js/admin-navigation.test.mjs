import assert from 'node:assert/strict';
import test from 'node:test';
import { Mail } from 'lucide-vue-next';
import AdminNavItem from '../../resources/js/components/admin/AdminNavItem.vue';
import { render } from './stubs.mjs';
import { activeAdminPage, favoritePages, openAdminGroup, searchAdminPages, sidebarItems, sidebarBadge } from '../../resources/js/support/adminNavigation.js';

const pages = [
    { key: 'overview', label: 'Overview', url: '/admin' },
    { key: 'plugins', label: 'Plugins', url: '/admin/plugins' },
    { key: 'marketplace', label: 'Plugin Marketplace', url: '/admin/plugins/marketplace', group: 'System' },
    { key: 'mail', label: 'Mail settings', url: '/admin/mail', group: 'Mail' },
    { key: 'site-pages', label: 'Pages', url: '/admin/pages', group: 'Website' },
    { key: 'admin-waitlist', label: 'Waiting list', url: '/admin/waitlist-entries', group: 'People' },
];

test('compact menu opens only the active or first preferred group', () => {
    const groups = [{ id: 'top', group: null, items: [{ key: 'overview' }] }, { id: 'people', group: 'People', items: [{ key: 'members' }] }, { id: 'media', group: 'Media', items: [{ key: 'servers' }] }];
    assert.equal(openAdminGroup(groups, 'servers', ['media']), 'media');
    assert.equal(openAdminGroup(groups, 'overview', ['people', 'media']), null);
    assert.equal(openAdminGroup(groups, 'overview', []), 'people');
});

test('most specific page wins for nested admin routes and query strings', () => {
    assert.equal(activeAdminPage(pages, 'plugins', '/admin/plugins/marketplace?q=x'), 'marketplace');
    assert.equal(activeAdminPage(pages, 'site-pages', '/admin/pages/3/edit'), 'site-pages');
    assert.equal(activeAdminPage(pages, 'admin-waitlist', '/admin/waitlist-entries'), 'admin-waitlist');
    assert.equal(activeAdminPage(pages, 'unknown', '/admin/unknown'), 'management');
});

test('favorites use authorized pages only, preserve order and remove duplicates', () => {
    assert.deepEqual(favoritePages(pages, ['mail', 'forbidden', 'overview', 'mail']).map(p => p.key), ['mail', 'overview']);
});

test('search includes pages from closed groups, matches multiword terms and favors exact titles', () => {
    assert.equal(searchAdminPages(pages, 'mail settings')[0].key, 'mail');
    assert.equal(searchAdminPages(pages, 'website pages')[0].key, 'site-pages');
    assert.equal(searchAdminPages(pages, 'marketplace')[0].key, 'marketplace');
});

test('pin is a separate accessible button and only the primary occurrence marks the active page', async () => {
    const item = { ...pages[3], icon: Mail };
    const primary = await render(AdminNavItem, { item, active: true, currentPage: true, pinned: true, canPin: true, badge: 3 });
    const duplicate = await render(AdminNavItem, { item, active: true, pinned: true, canPin: true });
    assert.match(primary, /aria-current="page"/);
    assert.match(primary, /aria-pressed="true"/);
    assert.match(primary, /Remove favorite: Mail settings/);
    assert.match(primary, /3 waiting/);
    assert.doesNotMatch(duplicate, /aria-current="page"/);
    assert.match(duplicate, /data-active="true"/);
    assert.doesNotMatch(await render(AdminNavItem, { item, canPin: false }), /<button/);
});

test('Danish pin and queue labels include the page name and exact count', async () => {
    const { setTranslations } = await import('../../resources/js/support/i18n.js');
    const { readFile } = await import('node:fs/promises');
    setTranslations(JSON.parse(await readFile('lang/da.json', 'utf8')), 'da');
    try {
        const item = { ...pages[3], label: 'Mail', icon: Mail };
        const html = await render(AdminNavItem, { item, canPin: true, badge: 101 });
        assert.match(html, /aria-label="Tilføj favorit: Mail"/);
        assert.match(html, /aria-label="101 venter"/);
        assert.match(await render(AdminNavItem, { item, canPin: true, pinned: true }), /Fjern favorit: Mail/);
    } finally {
        setTranslations({}, 'en');
    }
});

test('related admin pages have one primary category and a coherent local navigation', async () => {
    const { readFile } = await import('node:fs/promises');
    const layout = await readFile('resources/js/components/admin/AdminLayout.vue', 'utf8');
    for (const key of ['analytics-requests', 'plugins', 'marketplace', 'languages', 'alerts', 'admin-statistics']) {
        assert.equal(layout.split("{ key: '" + key + "',").length - 1, 1, key);
    }
    const group = name => layout.split("{ group: '" + name + "'")[1].split('] },')[0];
    assert.match(group('Requests'), /key: 'analytics-requests'/);
    assert.match(group('Insights'), /key: 'admin-statistics'/);
    assert.match(group('Website'), /key: 'plugins'/);
    assert.match(group('Website'), /key: 'marketplace'/);
    assert.match(group('Mail'), /key: 'alerts'/);
    const requests = await readFile('resources/js/pages/AdminRequestAnalytics.vue', 'utf8');
    assert.match(requests, /<RequestNav /);
    assert.doesNotMatch(requests, /<AnalyticsNav /);
    const statistics = await readFile('resources/js/pages/AdminStatistics.vue', 'utf8');
    assert.match(statistics, /<AnalyticsNav /);
});

test('sidebar uses a compact independently scrolling navigation and semantic group icons', async () => {
    const { readFile } = await import('node:fs/promises');
    const layout = await readFile('resources/js/components/admin/AdminLayout.vue', 'utf8');
    const css = await readFile('resources/theme/admin-experience.css', 'utf8');
    assert.match(layout, /class="cx-sidebar-head"/);
    assert.match(layout, /class="cx-nav-group-icon"/);
    assert.match(layout, /class="cx-nav-chevron"/);
    assert.match(css, /\.cx-sidebar \.cx-nav\s*\{[^}]*overflow-y: auto/s);
    assert.match(css, /env\(safe-area-inset-top/);
    assert.match(css, /env\(safe-area-inset-bottom/);
    assert.match(css, /\.cx-nav-group-toggle\[aria-expanded="true"\]/);
});

test('website tabs have one sidebar entry while all permitted pages remain searchable and pinnable', () => {
    const items = ['plugins', 'marketplace', 'languages', 'look', 'front-page', 'site-pages', 'pictures'].map(key => ({ key, label: key, url: '/' + key }));
    const group = { id: 'website', items };
    const visible = sidebarItems(group);
    assert.deepEqual(visible.map(item => item.key), ['plugins', 'marketplace', 'languages', 'look']);
    assert.deepEqual(visible[3].activeKeys, ['look', 'front-page', 'site-pages', 'pictures']);
    assert.equal(items.length, 7);
    assert.equal(favoritePages(items, ['pictures'])[0].key, 'pictures');
    assert.equal(sidebarItems({ id: 'website', items: items.filter(item => item.key !== 'look') })[3].key, 'front-page');
    assert.deepEqual(sidebarItems({ id: 'media', items }), items);
});

test('each shared tab family has a single authorized sidebar entry and retains its exact destinations', () => {
    const families = [
        ['people', ['admin-tickets', 'admin-extensions', 'admin-wishes'], 'members'],
        ['requests', ['request-queue', 'request-settings', 'analytics-requests']],
        ['insights', ['analytics', 'admin-statistics', 'analytics-live', 'analytics-members', 'analytics-servers', 'analytics-automation', 'alert-center', 'reports']],
        ['mail', ['mail', 'mail-texts', 'newsletters', 'mail-log'], 'alerts'],
        ['security', ['security', 'policies'], 'api-keys'],
    ];
    for (const [id, keys, independent] of families) {
        const items = [...keys, ...(independent ? [independent] : [])].map(key => ({ key, label: key, url: '/' + key }));
        const visible = sidebarItems({ id, items });
        assert.equal(visible.length, independent ? 2 : 1, id);
        assert.deepEqual(visible[0].activeKeys, keys, id);
        assert.equal(visible[0].url, '/' + keys[0], id);
        const restricted = sidebarItems({ id, items: items.slice(1) });
        assert.equal(restricted[0].url, '/' + keys[1], id);
        assert.ok(!restricted[0].activeKeys.includes(keys[0]), id);
        assert.equal(favoritePages(items, [keys.at(-1)])[0].key, keys.at(-1));
    }
});
test('combined entry preserves queue and support badges without counting the same badge twice', () => {
    const items = [{ key: 'request-queue', badge: 'request-settings' }, { key: 'request-settings' }, { key: 'analytics-requests' }];
    const item = sidebarItems({ id: 'requests', items })[0];
    assert.equal(sidebarBadge(item, { 'request-settings': 5, 'analytics-requests': 2 }), 7);
});

test('admissions, onboarding and community have one entry per shared tab family', () => {
    const make = keys => keys.map(key => ({ key, label: key, url: '/' + key }));
    const people = make(['members', 'admin-applications', 'admin-tickets', 'member-groups', 'admin-waitlist', 'admin-extensions', 'admin-wishes', 'wizard', 'wizard-bundles']);
    const visible = sidebarItems({ id: 'people', items: people });
    assert.deepEqual(visible.map(item => item.key), ['members', 'admin-applications', 'admin-tickets', 'member-groups']);
    assert.deepEqual(visible[3].activeKeys, ['member-groups', 'wizard', 'wizard-bundles']);
    const community = sidebarItems({ id: 'community', items: make(['club-moderation', 'movie-nights', 'challenges', 'announcements']) });
    assert.deepEqual(community.map(item => item.key), ['club-moderation', 'announcements']);
    assert.deepEqual(community[0].activeKeys, ['club-moderation', 'movie-nights', 'challenges']);
});
