import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const pages = {
    CommerceOrders: 'Orders',
    CommerceCapacity: 'Capacity',
    CommerceTax: 'Tax',
    CommercePromotions: 'Promotions',
};

for (const [page, label] of Object.entries(pages)) {
    test(`${page} gives its table scroll area a name and a keyboard stop`, () => {
        const source = readFileSync(new URL(`../../resources/js/commerce/${page}.vue`, import.meta.url), 'utf8');
        assert.match(source, new RegExp(`class="cx-table-wrap" role="region" tabindex="0" :aria-label="t\\('${label}'\\)"`));
    });
}
