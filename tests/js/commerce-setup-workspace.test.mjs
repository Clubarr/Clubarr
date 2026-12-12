import assert from 'node:assert/strict';
import test from 'node:test';
import CommerceSettings from '../../resources/js/commerce/CommerceSettings.vue';
import CommerceProducts from '../../resources/js/commerce/CommerceProducts.vue';
import { render } from './stubs.mjs';
import { activeAdminPage, openAdminGroup } from '../../resources/js/support/adminNavigation.js';

const common = {
    site: { name: 'Clubarr' }, viewer: { name: 'Admin' }, urls: {},
    current: 'commerce-settings', mode: 'off', obligations: [],
    values: { commerce_enabled: false, commerce_currency: 'DKK' }, currencies: ['DKK'],
    setupLinks: { 'commerce-settings': '/admin/commerce/settings', 'commerce-gateways': '/admin/commerce/settings/gateways' },
    gateways: [{ id: 'test', label: 'My sandbox', gateway: 'stripe', environment: 'sandbox', enabled: false, currencies: ['DKK'], webhookUrl: 'https://example.test/webhook' }],
    availableGateways: ['stripe', 'paypal'],
};

test('general settings has setup links but no provider account forms or webhook detail', async () => {
    const html = await render(CommerceSettings, { ...common, section: 'general' });
    assert.match(html, /Turn on Commerce/);
    assert.match(html, /Setup checklist/);
    assert.match(html, /href="\/admin\/commerce\/settings\/gateways"/);
    assert.doesNotMatch(html, /My sandbox|https:\/\/example.test\/webhook|Add gateway/);
});

test('gateway page shows existing accounts with technical details closed and no general save form', async () => {
    const html = await render(CommerceSettings, { ...common, section: 'gateways' });
    assert.match(html, /My sandbox/);
    assert.match(html, /Webhook settings/);
    assert.match(html, /Add gateway/);
    assert.doesNotMatch(html, /Turn on Commerce|https:\/\/example.test\/webhook|Client secret \(sandbox\)/);
});

test('gateway navigation selects the precise nested settings page', () => {
    const pages = [{ key: 'commerce-settings', url: '/admin/commerce/settings' }, { key: 'commerce-gateways', url: '/admin/commerce/settings/gateways' }];
    const active = activeAdminPage(pages, 'commerce-settings', '/admin/commerce/settings/gateways');
    assert.equal(active, 'commerce-gateways');
    assert.equal(openAdminGroup([{ group: 'Commerce setup', id: 'commerce-setup', items: pages }], active, ['commerce-setup']), 'commerce-setup');
});

test('catalogue starts with current products and leaves archived products out of the default list', async () => {
    const product = { id: 'draft', name: 'Current plan', kind: 'access', visible: 'members', active: false, archived: false, prices: [], readiness: [] };
    const html = await render(CommerceProducts, {
        current: 'commerce-products', site: { name: 'Clubarr' }, viewer: { name: 'Admin' }, urls: {},
        products: [product, { ...product, id: 'old', name: 'Archived plan', archived: true }], lines: [], categories: [],
    });
    assert.match(html, /Search products/);
    assert.match(html, /Current plan/);
    assert.doesNotMatch(html, /Archived plan/);
});

test('setup progress distinguishes saved configuration from release approval and links to the next authorized step', async () => {
    const html = await render(CommerceSettings, {
        ...common, section: 'general',
        setupStatus: { 'commerce-settings': 'configured', 'commerce-gateways': 'missing' },
        nextSetupKey: 'commerce-gateways',
    });
    assert.match(html, /1 of 2 configuration checks complete/);
    assert.match(html, /Next recommended step/);
    assert.match(html, /Configured/);
    assert.match(html, /Needs setup/);
    assert.match(html, /Configuration is not release approval/);
    assert.match(html, /Continue setup/);
});
