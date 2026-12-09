<script setup>
import { Link } from '@inertiajs/vue3';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, status: String, order: String, product: String, total: String, currency: String });
const messages = {
    paid: ['ok', 'Payment received. Delivery of the purchase has not happened yet.'],
    fulfilled: ['ok', 'Payment received and your purchase is ready.'],
    pending: ['info', 'Waiting for the payment to be confirmed. This page updates when you reload it.'],
    requires_action: ['info', 'The payment needs one more step at the payment provider.'],
    failed: ['fail', 'The payment did not go through. Nothing was charged.'],
    expired: ['fail', 'The checkout expired. Nothing was charged.'],
    capacity_review: ['warn', 'Payment received, but the product sold out at the same moment. Staff will contact you.'],
};
</script>

<template>
    <AppShell :title="t('Order')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head"><div class="mx-head-text"><h1>{{ product }}</h1><p>{{ t('Order') }} {{ order }}</p></div></header>
        <MxNotice :tone="(messages[status] ?? messages.pending)[0]" :title="t((messages[status] ?? messages.pending)[1])" role="status" />
        <MxSection :title="t('Total')"><p><strong>{{ total }} {{ currency }}</strong></p></MxSection>
        <div class="mx-head-actions"><Link class="mx-btn" href="/store">{{ t('Back to the store') }}</Link></div>
    </AppShell>
</template>
