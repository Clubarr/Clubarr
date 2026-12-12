<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { CircleHelp, ShoppingBag, Store } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, state: String, reasons: Array, products: Array, notForSale: Array, canBuy: Boolean, sandbox: Boolean, categories: Array, testCenterUrl: String });
const page = usePage();
const category = ref('');
const featured = computed(() => props.products.filter(p => p.featured && (!category.value || p.category === category.value)));
// Products grouped by product line, in the order the server gave (featured ones are shown above).
const groups = computed(() => {
    const map = new Map();
    for (const p of props.products.filter(p => !p.featured && (!category.value || p.category === category.value))) {
        const key = p.line ?? '';
        if (!map.has(key)) map.set(key, []);
        map.get(key).push(p);
    }
    return [...map.entries()].map(([line, items]) => ({ line, items }));
});
</script>

<template>
    <AppShell :title="t('Store')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('Store') }}</h1>
                <p>{{ t('Prices show whether tax is included. You see the final total and accept the terms before paying.') }}</p>
            </div>
            <div v-if="urls.billing" class="mx-head-actions"><Link class="mx-btn" :href="urls.billing">{{ t('Billing') }}</Link></div>
        </header>
        <MxNotice v-if="page.flash?.problem" tone="fail" :title="page.flash.problem" />
        <MxNotice v-if="state === 'open' && sandbox" tone="warn" :title="t('Test shop: payments are simulated and no real money moves.')" />
        <MxNotice v-if="state === 'open' && !canBuy" tone="info" :title="t('Preview: staff accounts cannot buy. Members see the products below.')" />
        <div v-if="testCenterUrl" class="mx-head-actions"><Link class="mx-btn mx-btn-primary" :href="testCenterUrl">{{ t('Test Center') }}</Link></div>

        <template v-if="state !== 'open'">
            <MxEmpty :icon="Store" :title="state === 'closed' ? t('The store is closed right now.') : t('The store is not open yet.')" :body="t('Check back later, or ask for help if you expected to buy something.')" />
            <MxNotice v-for="r in reasons" :key="r.code" tone="warn" :title="r.message" />
            <div class="mx-head-actions">
                <Link v-if="urls.help" class="mx-btn" :href="urls.help"><CircleHelp :size="16" aria-hidden="true" /> {{ t('Help') }}</Link>
                <Link class="mx-btn" :href="urls.home">{{ t('Back to home') }}</Link>
            </div>
        </template>

        <template v-else>
            <MxEmpty v-if="!products.length" :icon="ShoppingBag" :title="t('Nothing for sale right now.')" :body="t('New offers appear here when they are ready.')" />
            <div v-if="categories.length > 1" class="store-filter" role="group" :aria-label="t('Category')">
                <button type="button" class="mx-btn mx-btn-small" :aria-pressed="category === ''" @click="category = ''">{{ t('All') }}</button>
                <button v-for="c in categories" :key="c" type="button" class="mx-btn mx-btn-small" :aria-pressed="category === c" @click="category = c">{{ c }}</button>
            </div>
            <MxSection v-if="featured.length" :title="t('Featured')">
                <div class="mx-grid">
                    <article v-for="p in featured" :key="p.id" class="mx-card store-card">
                        <img v-if="p.image" :src="p.image" alt="" class="store-img" loading="lazy">
                        <p class="mx-hint">{{ p.kindLabel }}<template v-if="p.category"> · {{ p.category }}</template></p>
                        <h3><Link :href="p.url">{{ p.name }}</Link></h3>
                        <p v-if="p.description" class="store-desc">{{ p.description }}</p>
                        <ul v-if="p.limits.length" class="mx-facts" :aria-label="t('Who can buy')">
                            <li v-for="limit in p.limits" :key="limit">{{ limit }}</li>
                        </ul>
                        <div v-for="price in p.prices" :key="price.id" class="store-price">
                            <p><strong>{{ price.amount }} {{ price.currency }}</strong> <span class="mx-hint">{{ price.taxLabel }} · {{ price.term }}</span></p>
                            <Link class="mx-btn mx-btn-primary" :href="`/store/checkout/${price.id}`" :aria-label="`${t('Buy')} ${p.name}, ${price.term}`">{{ t('Buy') }}</Link>
                        </div>
                    </article>
                </div>
            </MxSection>
            <MxSection v-for="group in groups" :key="group.line" :title="group.line || t('Offers')">
                <div class="mx-grid">
                    <article v-for="p in group.items" :key="p.id" class="mx-card store-card">
                        <img v-if="p.image" :src="p.image" alt="" class="store-img" loading="lazy">
                        <p class="mx-hint">{{ p.kindLabel }}<template v-if="p.category"> · {{ p.category }}</template></p>
                        <h3><Link :href="p.url">{{ p.name }}</Link></h3>
                        <p v-if="p.description" class="store-desc">{{ p.description }}</p>
                        <ul v-if="p.limits.length" class="mx-facts" :aria-label="t('Who can buy')">
                            <li v-for="limit in p.limits" :key="limit">{{ limit }}</li>
                        </ul>
                        <div v-for="price in p.prices" :key="price.id" class="store-price">
                            <p><strong>{{ price.amount }} {{ price.currency }}</strong> <span class="mx-hint">{{ price.taxLabel }} · {{ price.term }}</span></p>
                            <Link class="mx-btn mx-btn-primary" :href="`/store/checkout/${price.id}`" :aria-label="`${t('Buy')} ${p.name}, ${price.term}`">{{ t('Buy') }}</Link>
                        </div>
                    </article>
                </div>
            </MxSection>

            <MxSection v-if="notForSale.length" :title="t('Not shown to members')" :intro="t('Only staff see this list.')">
                <ul class="mx-facts">
                    <li v-for="item in notForSale" :key="item.name"><strong>{{ item.name }}</strong> ({{ item.kind }}): {{ item.reasons.map(r => r.message).join(' ') }}</li>
                </ul>
            </MxSection>
        </template>
    </AppShell>
</template>

<style scoped>
.store-card { display: flex; flex-direction: column; gap: .5rem; overflow: hidden; }
.store-img { width: calc(100% + 2 * clamp(1rem, 2.4vw, 1.4rem)); margin: calc(-1 * clamp(1rem, 2.4vw, 1.4rem)) calc(-1 * clamp(1rem, 2.4vw, 1.4rem)) .25rem; aspect-ratio: 16 / 9; object-fit: cover; }
.store-card h3 a { color: inherit; text-decoration: none; }
.store-card h3 a:hover, .store-card h3 a:focus-visible { text-decoration: underline; }
.store-desc { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.store-filter { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .75rem; }
.store-filter [aria-pressed="true"] { background: var(--mx-accent-soft); border-color: var(--mx-accent); }
.store-card h3 { margin: 0; font-size: 1.1rem; }
.store-card > p { margin: 0; }
.store-price { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: .5rem .75rem; margin-top: auto; padding-top: .6rem; border-top: 1px solid var(--mx-line); }
.store-price p { margin: 0; font-variant-numeric: tabular-nums; }
</style>
