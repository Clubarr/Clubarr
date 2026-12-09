<script setup>
import { Link } from '@inertiajs/vue3';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, orders: Object });

const labels = {
    pending: 'Pending', requires_action: 'Requires action', paid: 'Paid', expired: 'Expired',
    failed: 'Failed', fulfilled_without_payment: 'Fulfilled without payment', fulfilled: 'Fulfilled',
    partially_fulfilled: 'Partially fulfilled', refunded: 'Refunded', partially_refunded: 'Partially refunded',
    disputed: 'Disputed', capacity_review: 'Capacity review',
};
const sources = { gateway: 'Gateway', manual: 'Manual', none: 'No payment' };
</script>

<template>
    <AppShell title="Orders" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Orders')" :description="t('Read-only purchase history. Payment and fulfilment actions arrive in later phases.')" />
        <Panel :title="t('Order history')" :description="t('Billing details are masked. Amounts and catalogue snapshots are retained as purchased.')">
            <div class="cx-table-wrap">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Order') }}</th><th>{{ t('Member') }}</th><th>{{ t('Product') }}</th><th>{{ t('Total') }}</th><th>{{ t('Source') }}</th><th>{{ t('Status') }}</th><th>{{ t('Created') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="order in orders.data" :key="order.id">
                            <td><code>{{ order.id }}</code></td><td>{{ order.buyer }}</td>
                            <td>{{ order.product }} <small>({{ order.items }})</small></td>
                            <td>{{ order.total }} {{ order.currency }}</td><td>{{ t(sources[order.source] ?? order.source) }}</td>
                            <td><span class="cx-badge">{{ t(labels[order.status] ?? order.status) }}</span></td>
                            <td>{{ order.created ? new Date(order.created).toLocaleString() : '—' }}</td>
                        </tr>
                        <tr v-if="!orders.data.length"><td colspan="7">{{ t('No orders yet.') }}</td></tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="orders.last_page > 1" class="cx-actions" :aria-label="t('Order pages')">
                <Link v-if="orders.prev_page_url" class="cx-btn" :href="orders.prev_page_url">{{ t('Previous') }}</Link>
                <span>{{ orders.current_page }} / {{ orders.last_page }}</span>
                <Link v-if="orders.next_page_url" class="cx-btn" :href="orders.next_page_url">{{ t('Next') }}</Link>
            </nav>
        </Panel>
    </AppShell>
</template>
