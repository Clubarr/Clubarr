import assert from 'node:assert/strict';
import test from 'node:test';
import AdminLayout from '../../resources/js/components/admin/AdminLayout.vue';
import { render } from './stubs.mjs';

test('admin account menu has a name independent of the visually hidden mobile text', async () => {
    const html = await render(AdminLayout, { site: { name: 'Clubarr' }, viewer: { name: 'Jordan Morris', role: 'Admin (staff)' }, urls: {} });
    const trigger = html.match(/<button[^>]*class="cx-menu-trigger"[^>]*>/)?.[0] ?? '';
    assert.match(trigger, /aria-label="JM Jordan Morris Admin account menu"/);
});
