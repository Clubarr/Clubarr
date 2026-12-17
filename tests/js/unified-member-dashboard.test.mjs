import assert from 'node:assert/strict';
import test from 'node:test';
import MemberHome from '../../resources/js/pages/MemberHome.vue';
import ServerTile from '../../resources/js/components/member/ServerTile.vue';
import { render } from './stubs.mjs';
import { setTranslations } from '../../resources/js/support/i18n.js';

const urls = { home: '/', requests: '/requests', find: '/find', access: '/my-access', club: '/club', help: '/help', join: '/join', account: '/profile', stats: '/my-stats', logout: '/logout', locale: '/profile/locale' };
const props = { site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls, current: 'home', accounts: [], membership: { state: 'none', servers: 0 }, warnings: [{ key: 'no_servers', tone: 'info', params: {}, action: { kind: 'help', url: '/help?source=servers' } }], announcements: [], maintenance: [], resume: null, stats: null };

test('empty dashboard has one actionable no-server message, an outlined access button and the original help link', async () => {
    setTranslations({}, 'en');
    const html = await render(MemberHome, props);
    assert.match(html, /class="mx-btn mx-btn-small"[^>]*>Manage access<\/a>/);
    assert.match(html, /No servers connected/);
    assert.doesNotMatch(html, /No media server yet|You are not on a server yet/);
    assert.match(html, /href="\/join"[^>]*>Enter invitation code<\/a>/);
    assert.match(html, /href="\/help\?source=servers"[^>]*>Contact the club<\/a>/);
});

test('expired membership still shows its warning when no accounts are connected', async () => {
    const html = await render(MemberHome, { ...props, membership: { state: 'expired', servers: 0, expires: '12 December' }, warnings: [] });
    assert.match(html, /Your access has ended/);
    assert.match(html, /No servers connected/);
});

test('all supported server tiles show their full name and playback action', async () => {
    for (const kind of ['plex', 'jellyfin', 'emby', 'silo']) {
        const name = kind + '-very-long-unbroken-server-name';
        const html = await render(ServerTile, { account: { id: 1, name, kind, type: kind, status: 'active', watch: 'https://media.example/' + kind } });
        assert.match(html, new RegExp(name));
        assert.doesNotMatch(html, /class="mx-truncate"/);
        assert.ok(html.includes('href="https://media.example/' + kind + '"'));
        assert.match(html, new RegExp('Watch now<span[^>]*> · ' + name));
    }
});

test('home prioritizes playback and links new titles to the permitted library search', async () => {
    const data = {
        ...props, warnings: [], accounts: [{ id: 2, status: 'active', name: 'Cinema', watch: '/play' }],
        resume: [{ title: 'North', percent: 42, poster: '/north', watch: '/play' }],
        fresh: [{ title: 'Sea & Sky', poster: '/sea', server: 'Cinema' }], upcoming: [],
    };
    const html = await render(MemberHome, data);
    assert.match(html, /role="search" action="\/find"/);
    assert.match(html, /<h1[^>]*>North<\/h1>/);
    assert.ok(html.indexOf('id="resume"') < html.indexOf('id="servers"'));
    const latest = await render(MemberHome, { ...data, resume: [] });
    assert.match(latest, /<h1[^>]*>Sea &amp; Sky<\/h1>/);
    assert.match(latest, /href="\/find\?q=Sea%20%26%20Sky"/);
    const hidden = await render(MemberHome, { ...data, resume: [], site: { portal: { discovery: false, library: false } } });
    assert.doesNotMatch(hidden, /role="search"|Sea &amp; Sky/);
    assert.match(hidden, /Explore your club/);
});
