<script setup>
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, orders: Object,
    canReveal: Boolean, reauthUrl: String, reauthenticated: Boolean, usesTwoFactor: Boolean,
});
const selected = ref(null);
const billing = ref(null);
const error = ref('');
const busy = ref(false);
const asking = ref(false);
let request = null;

function clearBilling() {
    request?.abort();
    request = null;
    billing.value = null;
    selected.value = null;
    error.value = '';
    asking.value = false;
    busy.value = false;
}
onBeforeUnmount(clearBilling);
async function reveal(order) {
    clearBilling();
    selected.value = order;
    await loadBilling();
}
async function loadBilling() {
    if (!selected.value?.billingUrl || !props.canReveal) return;
    const controller = new AbortController();
    request = controller;
    busy.value = true;
    error.value = '';
    try {
        const response = await fetch(selected.value.billingUrl, {
            signal: controller.signal, credentials: 'same-origin', cache: 'no-store',
            headers: { Accept: 'application/json' },
        });
        if (request !== controller) return;
        if (response.status === 423) {
            asking.value = true;
            return;
        }
        if (!response.ok) throw new Error('Billing unavailable');
        const result = await response.json();
        if (request === controller) billing.value = result.billing;
    } catch (e) {
        if (request === controller && e.name !== 'AbortError') error.value = t('Billing details could not be loaded.');
    } finally {
        if (request === controller) busy.value = false;
    }
}
function confirmed() {
    asking.value = false;
    loadBilling();
}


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
            <div class="cx-table-wrap" role="region" tabindex="0" :aria-label="t('Orders')">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Order') }}</th><th>{{ t('Member') }}</th><th>{{ t('Product') }}</th><th>{{ t('Total') }}</th><th>{{ t('Source') }}</th><th>{{ t('Status') }}</th><th>{{ t('Created') }}</th><th v-if="canReveal">{{ t('Billing') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="order in orders.data" :key="order.id">
                            <td><code>{{ order.id }}</code></td><td>{{ order.buyer }}</td>
                            <td>{{ order.product }} <small>({{ order.items }})</small></td>
                            <td>{{ order.total }} {{ order.currency }}</td><td>{{ t(sources[order.source] ?? order.source) }}</td>
                            <td><span class="cx-badge">{{ t(labels[order.status] ?? order.status) }}</span></td>
                            <td>{{ order.created ? new Date(order.created).toLocaleString() : '—' }}</td>
                            <td v-if="canReveal"><button v-if="order.billingUrl" class="cx-btn" @click="reveal(order)">{{ t('View billing') }}</button></td>
                        </tr>
                        <tr v-if="!orders.data.length"><td :colspan="canReveal ? 8 : 7">{{ t('No orders yet.') }}</td></tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="orders.last_page > 1" class="cx-actions" :aria-label="t('Order pages')">
                <Link v-if="orders.prev_page_url" class="cx-btn" :href="orders.prev_page_url">{{ t('Previous') }}</Link>
                <span>{{ orders.current_page }} / {{ orders.last_page }}</span>
                <Link v-if="orders.next_page_url" class="cx-btn" :href="orders.next_page_url">{{ t('Next') }}</Link>
            </nav>
        </Panel>
        <Panel v-if="selected" :title="t('Restricted billing details')" :description="selected.id">
            <button type="button" class="cx-btn" @click="clearBilling">{{ t('Hide details') }}</button>
            <p v-if="busy">{{ t('Loading…') }}</p>
            <p v-if="error" class="cx-error">{{ error }}</p>
            <p v-if="billing?.anonymized">{{ t('Billing details have been anonymized.') }}</p>
            <dl v-else-if="billing">
                <dt>{{ t('Name') }}</dt><dd>{{ billing.name ?? '—' }}</dd>
                <dt>{{ t('Company') }}</dt><dd>{{ billing.company ?? '—' }}</dd>
                <dt>{{ t('Address') }}</dt><dd><div v-for="(value, key) in billing.address ?? {}" :key="key">{{ value }}</div></dd>
                <dt>{{ t('Country') }}</dt><dd>{{ billing.country ?? '—' }}</dd>
                <dt>{{ t('VAT ID') }}</dt><dd>{{ billing.vat_id ?? '—' }}</dd>
            </dl>
        </Panel>
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="clearBilling" />
    </AppShell>
</template>
