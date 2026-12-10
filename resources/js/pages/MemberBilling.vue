<script setup>
import { Link } from '@inertiajs/vue3';
import { Receipt } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import BillingProfileForm from '../components/member/BillingProfileForm.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, orders: Array, profile: Object, countries: Array });
const date = iso => (iso ? new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : '');
</script>

<template>
    <AppShell :title="t('Billing')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text"><h1>{{ t('Billing') }}</h1><p>{{ t('Your orders and their payment and delivery status.') }}</p></div>
            <div v-if="urls.store" class="mx-head-actions"><Link class="mx-btn" :href="urls.store">{{ t('Store') }}</Link></div>
        </header>
        <MxSection :title="t('Orders')">
            <MxEmpty v-if="!orders.length" :icon="Receipt" :title="t('No orders yet.')" :body="urls.store ? t('Purchases from the store appear here.') : t('Purchases appear here when the store is open.')" />
            <ul v-else class="bill-list">
                <li v-for="o in orders" :key="o.id" class="mx-card bill-row">
                    <div class="bill-main">
                        <strong>{{ o.product }}</strong>
                        <span class="mx-hint">{{ date(o.createdAt) }} · {{ t('Order') }} <code>{{ o.id.slice(-8) }}</code></span>
                    </div>
                    <span class="bill-amount">{{ o.total }} {{ o.currency }}</span>
                    <span class="bill-status" :class="`is-${o.status.tone}`">{{ o.status.label }}</span>
                    <Link class="mx-btn mx-btn-small" :href="o.url" :aria-label="`${t('Details')}: ${o.product}`">{{ t('Details') }}</Link>
                </li>
            </ul>
        </MxSection>
        <MxSection :title="t('Billing details')" :intro="t('Used on receipts and to work out tax. Only staff with permission can see them.')">
            <BillingProfileForm :profile="profile" :countries="countries" />
        </MxSection>
    </AppShell>
</template>

<style scoped>
.bill-list { display: grid; gap: .6rem; margin: 0; padding: 0; list-style: none; }
.bill-row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto auto; align-items: center; gap: .5rem 1rem; padding: .8rem 1rem; }
.bill-main { display: grid; min-width: 0; gap: .15rem; }
.bill-main strong { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bill-amount { font-variant-numeric: tabular-nums; white-space: nowrap; }
.bill-status { padding: .15rem .55rem; border: 1px solid var(--mx-line); border-radius: 999px; font-size: .8rem; white-space: nowrap; }
.bill-status.is-ok { border-color: var(--mx-ok); background: var(--mx-ok-soft); }
.bill-status.is-fail { border-color: var(--mx-fail); background: var(--mx-fail-soft); }
.bill-status.is-warn { border-color: var(--mx-warn); background: var(--mx-warn-soft); }
@media (max-width: 40rem) {
    .bill-row { grid-template-columns: minmax(0, 1fr) auto; }
    .bill-status { justify-self: start; }
}
</style>
