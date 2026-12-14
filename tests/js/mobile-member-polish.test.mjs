import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import MemberHome from '../../resources/js/pages/MemberHome.vue';
import { render } from './stubs.mjs';
import { setTranslations } from '../../resources/js/support/i18n.js';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('home without servers keeps one Discover navigation entry and a compact welcome', async () => {
    setTranslations({}, 'en');
    const html = await render(MemberHome, { site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls: { home: '/', requests: '/requests', find: '/find', access: '/my-access', club: '/club', help: '/help', join: '/join', account: '/profile', stats: '/my-stats', logout: '/logout' }, current: 'home', accounts: [], membership: { state: 'none', servers: 0 }, warnings: [], announcements: [], maintenance: [], resume: null, stats: null });
    assert.doesNotMatch(html, /home-discover|hero-horizon/);
    assert.match(html, /class="(?=[^"]*\bportal-hero\b)(?=[^"]*\bis-artless\b)[^"]*"/);
    assert.match(html, /Welcome back, Anna/);
    assert.match(html, /No servers connected/);
    assert.match(html, /Enter invitation code/);
});

test('shared member and public controls theme autofill and home action colours', () => {
    const chrome = source('public/css/portal-chrome.css');
    assert.match(chrome, /\.mx-input:-webkit-autofill[^}]*-webkit-text-fill-color: var\(--mx-text\)[^}]*box-shadow:[^}]*var\(--mx-surface\)/);
    const home = source('resources/theme/pages/MemberHome.css');
    assert.doesNotMatch(home, /hero-horizon|min-height: 9rem/);
    assert.match(home, /\.home-action\s*\{[^}]*background: var\(--mx-button-secondary-bg\)[^}]*color: var\(--mx-button-secondary-text\)/);
    const discover = source('resources/theme/components/member/requests/DiscoverRails.css');
    assert.match(discover, /\[aria-pressed="true"\][^}]*box-shadow: inset/);
});
