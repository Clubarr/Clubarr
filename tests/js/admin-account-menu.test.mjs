import assert from 'node:assert/strict';
import test from 'node:test';
import AdminLayout from '../../resources/js/components/admin/AdminLayout.vue';
import { render } from './stubs.mjs';

test('admin account menu has a name independent of the visually hidden mobile text', async () => {
    const html = await render(AdminLayout, { site: { name: 'Clubarr' }, viewer: { name: 'Jordan Morris', role: 'Admin (staff)' }, urls: {} });
    const trigger = html.match(/<button[^>]*class="cx-menu-trigger"[^>]*>/)?.[0] ?? '';
    assert.match(trigger, /aria-label="JM Jordan Morris Admin account menu"/);
});

test('admin account popup exposes a disclosure with native links', async () => {
    const html = await render(AdminLayout, {
        site: { name: 'Clubarr' }, viewer: { name: 'Jordan Morris' }, urls: { account: '/profile', home: '/', logout: '/logout' },
    });
    const trigger = html.match(/<button[^>]*class="cx-menu-trigger"[^>]*>/)?.[0] ?? '';
    assert.match(trigger, /aria-controls="cx-account-menu"/);
    assert.doesNotMatch(trigger, /aria-haspopup/);
    const popup = html.match(/<div[^>]*id="cx-account-menu"[^>]*>[\s\S]*?<\/div>/)?.[0] ?? '';
    assert.match(popup, /href="\/profile"/);
    assert.doesNotMatch(popup, /role="menu/);
});
