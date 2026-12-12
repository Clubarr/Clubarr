import assert from 'node:assert/strict';
import test from 'node:test';
import danish from '../../lang/da.json' with { type: 'json' };
import StoreCheckout from '../../resources/js/commerce/StoreCheckout.vue';
import { setTranslations } from '../../resources/js/support/i18n.js';
import { render } from './stubs.mjs';

for (const [locale, accept, read] of [
    ['en', 'I accept Terms', 'Read Terms (opens in a new tab)'],
    ['da', 'Jeg accepterer Terms', 'Læs Terms (åbner i en ny fane)'],
]) {
    test(`checkout separates accepting a document from opening it in ${locale}`, async () => {
        setTranslations(locale === 'da' ? danish : {}, locale);
        try {
            const html = await render(StoreCheckout, {
                current: 'store', site: { name: 'Clubarr' }, viewer: { name: 'Member' },
                urls: { home: '/', account: '/profile', store: '/store' },
                product: { name: 'Plan' }, documents: [{ document: 'terms', hash: 'version', slug: 'terms', title: 'Terms' }],
                countries: [], legalReady: true,
            });
            const label = html.match(/<label[^>]*>\s*<input\b[^>]*type="checkbox"[^>]*>[\s\S]*?<\/label>/)?.[0] ?? '';
            assert.ok(label.includes(accept));
            assert.doesNotMatch(label, /<a\b/);
            const link = html.match(/<a\b[^>]*href="\/p\/terms"[^>]*>[\s\S]*?<\/a>/)?.[0] ?? '';
            assert.ok(link.includes(read));
        } finally {
            setTranslations({}, 'en');
        }
    });
}


test('discount input does not reference an absent error on initial render', async () => {
    const html = await render(StoreCheckout, {
        current: 'store', site: { name: 'Clubarr' }, viewer: { name: 'Member' },
        urls: { home: '/', account: '/profile', store: '/store' },
        product: { name: 'Plan' }, documents: [], countries: [], legalReady: true, canBuy: true, promotionsAvailable: true,
    });
    const input = html.match(/<input[^>]*name="promotion_code"[^>]*>/)?.[0] ?? '';
    assert.ok(input);
    assert.doesNotMatch(input, /aria-describedby=/);
});
