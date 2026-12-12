import assert from 'node:assert/strict';
import test from 'node:test';
import danish from '../../lang/da.json' with { type: 'json' };
import StoreProduct from '../../resources/js/commerce/StoreProduct.vue';
import { setTranslations } from '../../resources/js/support/i18n.js';
import { render } from './stubs.mjs';

const plan = {
    id: 'cinema', name: 'Cinema', url: '/store/cinema', limits: [],
    prices: [
        { id: 'monthly', amount: '50', currency: 'DKK', term: '1 måned' },
        { id: 'yearly', amount: '500', currency: 'DKK', term: '1 år' },
    ],
};

test('the comparison has a named keyboard entry and distinguishes each price link in Danish', async () => {
    setTranslations(danish, 'da');
    try {
        const html = await render(StoreProduct, {
            site: { name: 'Clubarr' }, viewer: { name: 'Anna' },
            urls: { home: '/', account: '/profile', store: '/store' }, current: 'store',
            canBuy: true, product: plan, compare: [plan],
        });
        const region = html.match(/<div\b[^>]*class="sp-compare-wrap"[^>]*>/)?.[0] ?? '';
        assert.match(region, /role="region"/);
        assert.match(region, /tabindex="0"/);
        assert.match(region, /aria-label="Sammenlign planer"/);
        const links = [...html.matchAll(/<a\b[^>]*>/g)].map(([link]) => link);
        assert.ok(links.some(link => link.includes('href="/store/checkout/monthly"') && link.includes('aria-label="Køb Cinema, 1 måned, 50 DKK"')));
        assert.ok(links.some(link => link.includes('href="/store/checkout/yearly"') && link.includes('aria-label="Køb Cinema, 1 år, 500 DKK"')));
    } finally {
        setTranslations({}, 'en');
    }
});
