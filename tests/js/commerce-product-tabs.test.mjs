import assert from 'node:assert/strict';
import test from 'node:test';
import CommerceProducts from '../../resources/js/commerce/CommerceProducts.vue';
import { render } from './stubs.mjs';

test('product tabs name their panels and leave Promotions in the page navigation', async () => {
    const html = await render(CommerceProducts, {
        current: 'commerce-products', site: { name: 'Clubarr' }, viewer: { name: 'Admin' },
        urls: {}, products: [], lines: [],
    });
    const list = html.match(/<div[^>]*role="tablist"[^>]*>[\s\S]*?<\/div>/)?.[0] ?? '';
    assert.match(list, /id="product-tab-products"[^>]*aria-controls="product-panel-products"[^>]*tabindex="0"/);
    assert.match(list, /id="product-tab-lines"[^>]*aria-controls="product-panel-lines"[^>]*tabindex="-1"/);
    assert.doesNotMatch(list, /\/admin\/commerce\/promotions/);
    assert.match(html, /href="\/admin\/commerce\/promotions"/);
    for (const id of ['products', 'lines']) {
        assert.match(html, new RegExp(`id="product-panel-${id}"[^>]*role="tabpanel"[^>]*aria-labelledby="product-tab-${id}"`));
    }
});
