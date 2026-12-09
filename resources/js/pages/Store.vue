<script setup>
import { Link } from '@inertiajs/vue3';
import { ShoppingBag } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import { t } from '../support/i18n.js';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, products: Array });
</script>

<template>
    <AppShell :title="t('Store')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head"><div class="mx-head-text"><h1>{{ t('Store') }}</h1><p>{{ t('Prices include everything you pay. You confirm the terms before paying.') }}</p></div></header>
        <MxEmpty v-if="!products.length" :icon="ShoppingBag" :title="t('Nothing for sale right now.')" />
        <div v-else class="mx-grid">
            <article v-for="p in products" :key="p.id" class="mx-card">
                <h2>{{ p.name }}</h2>
                <p v-if="p.description">{{ p.description }}</p>
                <p v-if="p.credits">{{ t(':n request credits', { n: p.credits }) }}</p>
                <ul class="mx-facts">
                    <li v-for="price in p.prices" :key="price.id">
                        <strong>{{ price.amount }} {{ price.currency }}</strong>
                        <span v-if="price.access_days"> · {{ t(':n days of access', { n: price.access_days }) }}</span>
                        <Link class="mx-btn mx-btn-primary" :href="`/store/checkout/${price.id}`">{{ t('Buy') }}</Link>
                    </li>
                </ul>
            </article>
        </div>
    </AppShell>
</template>
