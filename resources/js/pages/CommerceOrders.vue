<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, orders: Object,
    canReveal: Boolean, canRefund: Boolean, reauthUrl: String, reauthenticated: Boolean, usesTwoFactor: Boolean,
});
const page = usePage();
const refundOrder = ref(null);
const refundAmount = ref('');
const refundConfirmed = ref(false);
const refundBusy = ref(false);
const refundUncertain = ref(false);
const refundError = ref('');
const refundReauth = ref(false);
function openRefund(order) {
    clearBilling();
    refundOrder.value = order;
    refundAmount.value = '';
    refundConfirmed.value = false;
    refundUncertain.value = false;
    refundError.value = '';
}
function closeRefund() {
    if (refundBusy.value) return;
    refundOrder.value = null;
    refundReauth.value = false;
}
async function submitRefund() {
    if (!refundOrder.value?.refundUrl || !refundConfirmed.value || refundBusy.value || refundUncertain.value) return;
    refundBusy.value = true;
    refundError.value = '';
    try {
        const response = await fetch(refundOrder.value.refundUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify({ amount: refundAmount.value, confirmed: true, request_key: refundOrder.value.refundRequestKey }),
        });
        if (response.status === 423) {
            refundReauth.value = true;
            return;
        }
        if (!response.ok) {
            refundError.value = t('The sandbox refund could not be completed. Check the amount and review queue.');
            refundUncertain.value = response.status !== 422;
            return;
        }
        const result = await response.json();
        if (result.status !== 'succeeded') throw new Error('Uncertain refund');
        refundOrder.value = null;
        router.reload();
    } catch {
        refundError.value = t('The refund result is uncertain. Do not retry; contact staff for review.');
        refundUncertain.value = true;
    } finally {
        refundBusy.value = false;
    }
}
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
                    <thead><tr><th>{{ t('Order') }}</th><th>{{ t('Member') }}</th><th>{{ t('Product') }}</th><th>{{ t('Total') }}</th><th>{{ t('Source') }}</th><th>{{ t('Status') }}</th><th>{{ t('Created') }}</th><th v-if="canReveal">{{ t('Billing') }}</th><th v-if="canRefund">{{ t('Sandbox refund') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="order in orders.data" :key="order.id">
                            <td><code>{{ order.id }}</code></td><td>{{ order.buyer }}</td>
                            <td>{{ order.product }} <small>({{ order.items }})</small></td>
                            <td>{{ order.total }} {{ order.currency }}</td><td>{{ t(sources[order.source] ?? order.source) }}</td>
                            <td><span class="cx-badge">{{ t(labels[order.status] ?? order.status) }}</span></td>
                            <td>{{ order.created ? new Date(order.created).toLocaleString() : '—' }}</td>
                            <td v-if="canReveal"><button v-if="order.billingUrl" class="cx-btn" @click="reveal(order)">{{ t('View billing') }}</button></td>
                            <td v-if="canRefund"><button v-if="order.refundUrl" type="button" class="cx-btn" :disabled="refundBusy || refundUncertain" @click="openRefund(order)">{{ t('Sandbox refund') }}</button></td>
                        </tr>
                        <tr v-if="!orders.data.length"><td :colspan="7 + Number(canReveal) + Number(canRefund)">{{ t('No orders yet.') }}</td></tr>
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
        <Panel v-if="refundOrder" :title="t('Sandbox refund')" :description="refundOrder.id">
            <form class="cx-settings-fields" @submit.prevent="submitRefund">
                <p>{{ t('This is a test refund. A full refund can change sandbox member access if that policy is enabled.') }}</p>
                <label class="cx-field"><span>{{ t('Amount') }} ({{ refundOrder.currency }})</span><input v-model.trim="refundAmount" inputmode="decimal" maxlength="20" required :disabled="refundBusy || refundUncertain" /></label>
                <label><input v-model="refundConfirmed" type="checkbox" required :disabled="refundBusy || refundUncertain" /> {{ t('I confirm this sandbox refund.') }}</label>
                <p v-if="refundError" class="cx-error" role="alert">{{ refundError }}</p>
                <div class="cx-actions">
                    <button class="cx-btn" type="button" :disabled="refundBusy" @click="closeRefund">{{ t('Cancel') }}</button>
                    <button class="cx-btn" :disabled="!refundConfirmed || !refundAmount || refundBusy || refundUncertain">{{ t('Confirm sandbox refund') }}</button>
                </div>
            </form>
        </Panel>
        <ReauthDialog :open="refundReauth" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="refundReauth = false" @close="refundReauth = false" />
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="clearBilling" />
    </AppShell>
</template>
