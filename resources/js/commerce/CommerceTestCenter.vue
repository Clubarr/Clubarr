<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, prices: Array, subscriptionPrices: Array, accounts: Array,
    result: Object, canRefresh: Boolean, reauthenticated: Boolean, reauthUrl: String,
    usesTwoFactor: Boolean, startUrl: String, verifyUrl: String,
});
const form = useForm({ price: '', account: '', outcome: 'succeeded', confirmed: false });
const verification = useForm({});
const mode = ref('payment');
const availablePrices = computed(() => mode.value === 'subscription' ? props.subscriptionPrices : props.prices);
const availableAccounts = computed(() => mode.value === 'subscription' ? props.accounts.filter(a => a.gateway === 'fake') : props.accounts);
const selected = computed(() => availableAccounts.value.find(a => a.id === form.account));
const price = computed(() => availablePrices.value.find(p => p.id === form.price));
watch(mode, () => {
    form.price = '';
    form.account = '';
    form.outcome = mode.value === 'subscription' ? 'subscription' : 'succeeded';
    form.confirmed = false;
});
watch(() => form.account, () => {
    if (mode.value === 'payment' && selected.value?.gateway !== 'fake') form.outcome = 'succeeded';
});
const asking = ref(false);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);
let pending = null;
function guarded(action) {
    if (Date.now() - confirmedAt.value > 9.5 * 60_000) { pending = action; asking.value = true; return; }
    action();
}
function confirmed() {
    asking.value = false;
    confirmedAt.value = Date.now();
    const action = pending;
    pending = null;
    action?.();
}
function start() { guarded(() => form.post(props.startUrl, { preserveScroll: true, onSuccess: () => { form.confirmed = false; } })); }
function verify() { guarded(() => verification.post(props.verifyUrl, { preserveScroll: true })); }
const names = { fake: 'FakeGateway', stripe: 'Stripe', paypal: 'PayPal' };
const statuses = { succeeded: 'Succeeded', pending: 'Pending', failed: 'Failed', canceled: 'Canceled', refunded: 'Refunded', partially_refunded: 'Partially refunded', active: 'Active', renewed: 'Renewed', past_due: 'Past due' };
</script>

<template>
    <AppShell title="Test Center" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Test Center')" :description="t('Test sandbox payments against an existing product without changing member access.')" />
        <Notice />
        <Panel :title="t('Sandbox checkout')" :description="t('Only the stored base price is tested. Tax, orders, invoices and membership delivery are not tested here.')">
            <label class="cx-field">
                <span>{{ t('Test scenario') }}</span>
                <select v-model="mode" :disabled="form.processing">
                    <option value="payment">{{ t('One-time payment and refund') }}</option>
                    <option value="subscription">{{ t('FakeGateway subscription lifecycle') }}</option>
                </select>
            </label>
            <p v-if="mode === 'subscription'" class="cx-hint">{{ t('Simulates activation, paid renewal, failed renewal and cancellation. No real subscription is created.') }}</p>
            <p v-if="!availablePrices.length" class="cx-hint">{{ mode === 'subscription' ? t('Add an active recurring price without a trial in the shop currency.') : t('Add an active one-time product price in the shop currency.') }}</p>
            <p v-if="!availableAccounts.length" class="cx-hint">{{ t('Enable a sandbox gateway that supports the shop currency.') }}</p>
            <form v-if="availablePrices.length && availableAccounts.length" class="cx-settings-fields" @submit.prevent="start">
                <label class="cx-field">
                    <span>{{ t('Product') }}</span>
                    <select v-model="form.price" required>
                        <option value="">{{ t('Choose…') }}</option>
                        <option v-for="p in availablePrices" :key="p.id" :value="p.id">{{ p.name }} · {{ p.amount }} {{ p.currency }}<template v-if="p.interval"> · {{ p.intervalCount }} {{ t(p.interval) }}</template></option>
                    </select>
                    <small v-if="form.errors.price" class="cx-error">{{ form.errors.price }}</small>
                </label>
                <label class="cx-field">
                    <span>{{ t('Gateway') }}</span>
                    <select v-model="form.account" required>
                        <option value="">{{ t('Choose…') }}</option>
                        <option v-for="a in availableAccounts" :key="a.id" :value="a.id">{{ names[a.gateway] }} · {{ a.label }}</option>
                    </select>
                    <small v-if="form.errors.account" class="cx-error" role="alert">{{ form.errors.account }}</small>
                </label>
                <label v-if="mode === 'payment' && selected?.gateway === 'fake'" class="cx-field">
                    <span>{{ t('Expected outcome') }}</span>
                    <select v-model="form.outcome">
                        <option value="succeeded">{{ t('Succeeded') }}</option>
                        <option value="failed">{{ t('Failed') }}</option>
                        <option value="canceled">{{ t('Canceled') }}</option>
                        <option value="refunded">{{ t('Successful payment and full refund') }}</option>
                    </select>
                    <small v-if="form.errors.outcome" class="cx-error">{{ form.errors.outcome }}</small>
                </label>
                <p v-if="price"><strong>{{ t('Total') }}: {{ price.amount }} {{ price.currency }}</strong></p>
                <label class="cx-check">
                    <input v-model="form.confirmed" type="checkbox" required>
                    {{ t('I confirm this is a sandbox payment test, not a member purchase.') }}
                </label>
                <small v-if="form.errors.confirmed" class="cx-error">{{ form.errors.confirmed }}</small>
                <div><button class="cx-btn is-primary" :disabled="form.processing || !form.confirmed || !price || !selected">{{ t('Run test purchase') }}</button></div>
            </form>
        </Panel>
        <Panel v-if="result" :title="t('Last test result')">
            <div class="cx-settings-fields">
                <p><strong>{{ result.product }}</strong> · {{ names[result.gateway] }} · {{ result.amount }} {{ result.currency }}</p>
                <p role="status">{{ t('Status') }}: <strong class="cx-badge">{{ t(statuses[result.status] ?? result.status) }}</strong></p>
                <ol v-if="result.steps?.length">
                    <li v-for="(step, index) in result.steps" :key="index">{{ t(statuses[step] ?? step) }}</li>
                </ol>
                <p class="cx-hint">{{ t('No order or membership was created. Verify the provider result after returning from checkout.') }}</p>
                <form v-if="canRefresh" @submit.prevent="verify">
                    <button class="cx-btn" :disabled="verification.processing">{{ t('Verify sandbox payment') }}</button>
                    <p v-if="verification.errors.account" class="cx-error" role="alert">{{ verification.errors.account }}</p>
                </form>
            </div>
        </Panel>
        <Panel :title="t('Full purchase flow')">
            <p>{{ t('End-to-end order, invoice and membership delivery tests still require a dedicated test installation and member account. The provider diagnostics do not create these records.') }}</p>
        </Panel>
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="asking = false" />
    </AppShell>
</template>
