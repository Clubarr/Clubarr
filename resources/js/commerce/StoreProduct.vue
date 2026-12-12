<script setup>
import { Link } from '@inertiajs/vue3';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, product: Object, compare: Array, canBuy: Boolean, testCenterUrl: String });
</script>

<template>
    <AppShell :title="product.name" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <nav class="mx-hint sp-crumbs" :aria-label="t('Breadcrumb')"><Link :href="urls.store">{{ t('Store') }}</Link> / {{ product.name }}</nav>
        <MxNotice v-if="!canBuy" tone="info" :title="t('Preview: staff accounts cannot buy. Members see the products below.')" />
        <div v-if="testCenterUrl" class="mx-head-actions"><Link class="mx-btn mx-btn-primary" :href="testCenterUrl">{{ t('Test Center') }}</Link></div>
        <article class="sp-hero mx-card">
            <img v-if="product.image" :src="product.image" alt="" class="sp-image" loading="lazy">
            <div class="sp-body">
                <p class="mx-hint">{{ product.kindLabel }}<template v-if="product.line"> · {{ product.line }}</template></p>
                <h1>{{ product.name }}</h1>
                <p v-if="product.description" class="sp-desc">{{ product.description }}</p>
                <ul v-if="product.limits.length" class="mx-facts" :aria-label="t('Who can buy')"><li v-for="l in product.limits" :key="l">{{ l }}</li></ul>
                <div v-for="price in product.prices" :key="price.id" class="sp-price">
                    <p><strong>{{ price.amount }} {{ price.currency }}</strong> <span class="mx-hint">{{ price.taxLabel }} · {{ price.term }}</span></p>
                    <Link class="mx-btn mx-btn-primary" :href="`/store/checkout/${price.id}`">{{ t('Buy') }}</Link>
                </div>
            </div>
        </article>

        <MxSection v-if="compare.length" :title="t('Compare plans')">
            <div class="sp-compare-wrap" role="region" tabindex="0" :aria-label="t('Compare plans')">
                <table class="sp-compare">
                    <thead><tr><th scope="col">{{ t('Plan') }}</th><th scope="col">{{ t('Price') }}</th><th scope="col">{{ t('Term') }}</th><th scope="col"><span class="mx-sr">{{ t('Action') }}</span></th></tr></thead>
                    <tbody>
                        <template v-for="plan in compare" :key="plan.id">
                            <tr v-for="(price, i) in plan.prices" :key="price.id" :aria-current="plan.id === product.id ? 'true' : undefined">
                                <th v-if="i === 0" scope="row" :rowspan="plan.prices.length"><Link class="mx-link" :href="plan.url">{{ plan.name }}</Link></th>
                                <td>{{ price.amount }} {{ price.currency }} <span class="mx-hint">{{ price.taxLabel }}</span></td>
                                <td>{{ price.term }}</td>
                                <td><Link class="mx-btn mx-btn-small" :href="`/store/checkout/${price.id}`" :aria-label="t('Buy :plan, :term, :amount', { plan: plan.name, term: price.term, amount: `${price.amount} ${price.currency}` })">{{ t('Buy') }}</Link></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </MxSection>
    </AppShell>
</template>

<style scoped>
.sp-crumbs { margin-bottom: .75rem; }
.sp-hero { display: grid; gap: 1rem; padding: 0; overflow: hidden; }
.sp-image { width: 100%; aspect-ratio: 16 / 7; object-fit: cover; display: block; }
.sp-body { display: grid; gap: .6rem; padding: 1rem 1.2rem 1.2rem; }
.sp-body h1 { margin: 0; }
.sp-desc { margin: 0; white-space: pre-line; }
.sp-price { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: .5rem .75rem; padding-top: .6rem; border-top: 1px solid var(--mx-line); }
.sp-price p { margin: 0; font-variant-numeric: tabular-nums; }
.sp-compare-wrap { overflow-x: auto; }
.sp-compare { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
.sp-compare th, .sp-compare td { padding: .55rem .6rem; border-bottom: 1px solid var(--mx-line); text-align: left; vertical-align: middle; }
.sp-compare tr[aria-current] th, .sp-compare tr[aria-current] td { background: var(--mx-surface); font-weight: 600; }
@media (min-width: 52rem) { .sp-hero:has(.sp-image) { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } .sp-image { height: 100%; aspect-ratio: auto; } }
</style>
