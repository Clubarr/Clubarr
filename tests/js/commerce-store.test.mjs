import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import MemberLayout from '../../resources/js/components/member/MemberLayout.vue';
import { setTranslations } from '../../resources/js/support/i18n.js';
import { render } from './stubs.mjs';

const urls = { home: '/', requests: '/requests', access: '/my-access', club: '/club', help: '/help', account: '/profile', store: '/store' };

test('store pages use the member shell, not the admin layout', () => {
    const shell = readFileSync(new URL('../../resources/js/components/AppShell.vue', import.meta.url), 'utf8');
    const members = shell.match(/const admin = computed\(\(\) => props\.area \? props\.area === 'admin' : !\[([^\]]+)\]/)[1];
    assert.ok(members.includes("'store'"), 'AppShell must treat the store as a member page');
});

test('store is in the primary member navigation and marked current', async () => {
    setTranslations({}, 'en');
    const html = await render(MemberLayout, { title: 'Store', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls, current: 'store', badges: {} }, { default: () => '' });
    const current = [...html.matchAll(/<a\b[^>]*>/g)].map(m => m[0]).filter(tag => tag.includes('aria-current="page"')).map(tag => tag.match(/href="([^"]+)"/)[1]);
    assert.ok(current.length > 0 && current.every(href => href === '/store'), `current links: ${current}`);
});

test('no store link without a store url', async () => {
    setTranslations({}, 'en');
    const html = await render(MemberLayout, { title: 'Home', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls: { ...urls, store: null }, current: 'home', badges: {} }, { default: () => '' });
    assert.ok(!html.includes('href="/store"'));
});

test('the bottom tab bar keeps at most five items and moves Store to the account menu', async () => {
    setTranslations({}, 'en');
    const html = await render(MemberLayout, { title: 'Home', site: { name: 'Kino' }, viewer: { name: 'Anna' }, urls, current: 'home', badges: {} }, { default: () => '' });
    const tabbar = html.match(/<nav class="mx-tabbar"[\s\S]*?<\/nav>/)[0];
    assert.equal((tabbar.match(/<a\b/g) ?? []).length, 5);
    assert.ok(!tabbar.includes('href="/store"'));
    assert.ok(html.includes('href="/store"'), 'Store stays reachable');
});
