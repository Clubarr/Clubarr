<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    storefrontUrl: String, mode: String, obligations: Array, values: Object, currencies: Array, currencyLocked: Boolean, gateways: Array, availableGateways: Array, reauthenticated: Boolean, testPurchaseAvailable: Boolean, saveUrl: String, reauthUrl: String, usesTwoFactor: Boolean,
});
const page = usePage();
const form = useForm({ ...props.values });
const asking = ref(false);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);

const modes = {
    off: ['Off', 'Commerce has never been turned on. Nothing is sold and members see nothing.'],
    active: ['Active', 'The storefront is open and members can buy.'],
    storefront_closed: ['Storefront closed', 'No new purchases. Existing orders, renewals, refunds and documents are still handled.'],
    disabled: ['Turned off', 'Commerce is off. Earlier documents stay available.'],
};
const status = computed(() => modes[props.mode] ?? modes.off);

// Sensitive actions ask for a fresh confirmation first; the server checks the same window.
let pending = null;
function guarded(action) {
    if (Date.now() - confirmedAt.value > 9.5 * 60_000) { pending = action; asking.value = true; return; }
    action();
}
function save() { guarded(() => form.post(props.saveUrl, { preserveScroll: true })); }
function confirmed() { asking.value = false; confirmedAt.value = Date.now(); const action = pending; pending = null; action?.(); }

const testPurchaseForm = useForm({ outcome: 'succeeded' });
function testPurchase() { guarded(() => testPurchaseForm.post('/admin/commerce/settings/test-purchase', { preserveScroll: true })); }

const gatewayNames = { fake: 'Test gateway (no real money)', stripe: 'Stripe (test mode)', paypal: 'PayPal (sandbox)' };
const gatewayForm = useForm({ gateway: props.availableGateways[0] ?? '', label: '', secret_key: '', webhook_secret: '', client_id: '', client_secret: '', webhook_id: '' });
const addable = computed(() => props.availableGateways.filter(g => !props.gateways.some(a => a.gateway === g)));
function addGateway() { guarded(() => gatewayForm.post('/admin/commerce/gateways', { preserveScroll: true, onSuccess: () => gatewayForm.reset('label', 'secret_key', 'webhook_secret', 'client_id', 'client_secret', 'webhook_id') })); }
function testGateway(a) { router.post(`/admin/commerce/gateways/${a.id}/test`, {}, { preserveScroll: true }); }
function toggleGateway(a) { guarded(() => router.post(`/admin/commerce/gateways/${a.id}/enabled`, { enabled: !a.enabled }, { preserveScroll: true })); }
function copy(text) { navigator.clipboard?.writeText(text); }
// Rotation: the previous secret (or PayPal webhook id) keeps verifying for 24 hours.
const rotating = ref(null);
const rotateForm = useForm({ value: '' });
function rotate(a) { guarded(() => rotateForm.post(`/admin/commerce/gateways/${a.id}/webhook-secret`, { preserveScroll: true, onSuccess: () => { rotating.value = null; rotateForm.reset(); } })); }
</script>

<template>
    <AppShell title="Commerce settings" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Commerce settings')" :description="t('Turn Commerce on and choose the shop currency.')">
            <Link v-if="storefrontUrl" :href="storefrontUrl" class="cx-btn">{{ t('Storefront') }}</Link>
        </PageHeader>
        <Notice />
        <p v-if="page.flash.problem" class="cx-error" role="alert">{{ page.flash.problem }}</p>

        <Panel :title="t('Status')">
            <p><strong class="cx-badge" :data-mode="mode">{{ t(status[0]) }}</strong> {{ t(status[1]) }}</p>
            <ul v-if="obligations.length" class="cx-list">
                <li v-for="item in obligations" :key="item">{{ item }}</li>
            </ul>
        </Panel>

        <form class="cx-settings-layout" @submit.prevent="save">
            <Panel :title="t('General & storefront')" :description="t('Payment gateways, tax and seller details follow in the next steps of 1.1.')">
                <div class="cx-settings-fields">
                    <label class="cx-check">
                        <input v-model="form.commerce_enabled" type="checkbox" :disabled="form.processing"> {{ t('Turn on Commerce') }}
                    </label>
                    <small v-if="form.errors.commerce_enabled" class="cx-error">{{ form.errors.commerce_enabled }}</small>

                    <label class="cx-field">
                        <span>{{ t('Shop currency') }}</span>
                        <select v-model="form.commerce_currency" :disabled="form.processing || !form.commerce_enabled || currencyLocked" :required="form.commerce_enabled">
                            <option value="">{{ t('Choose…') }}</option>
                            <option v-for="code in currencies" :key="code" :value="code">{{ code }}</option>
                        </select>
                        <small class="cx-hint">{{ currencyLocked ? t('Locked: prices exist in this currency.') : t('One currency for the shop. It is locked once the first price exists.') }}</small>
                        <small v-if="form.errors.commerce_currency" class="cx-error">{{ form.errors.commerce_currency }}</small>
                    </label>

                    <p class="cx-hint">{{ t('Open or close the storefront under Commerce → Products.') }}</p>
                </div>
            </Panel>
            <div class="cx-settings-actions">
                <button class="cx-btn is-primary" :disabled="form.processing">{{ t('Save Commerce settings') }}</button>
            </div>
        </form>

        <Panel :title="t('Gateways')" :description="t('Payment accounts in sandbox mode. Stripe accepts test-mode keys only and PayPal the sandbox only; checkout through them opens when delivery supports it.')">
            <p v-if="!gateways.length && !availableGateways.length" class="cx-hint">{{ t('No gateway can be added on this installation yet.') }}</p>
            <div v-for="a in gateways" :key="a.id" class="cx-settings-fields">
                <p>
                    <strong>{{ a.label }}</strong> · {{ t(gatewayNames[a.gateway] ?? a.gateway) }} · {{ t(a.environment) }}
                    · <span class="cx-badge">{{ a.enabled ? t('Enabled') : t('Disabled') }}</span>
                </p>
                <p class="cx-hint">
                    {{ t('Webhook URL') }}: <code>{{ a.webhookUrl }}</code>
                    <button type="button" class="cx-btn" @click="copy(a.webhookUrl)">{{ t('Copy') }}</button>
                    <button v-if="a.gateway === 'stripe' || a.gateway === 'paypal'" type="button" class="cx-btn" @click="rotating = rotating === a.id ? null : a.id">{{ a.gateway === 'stripe' ? t('Change signing secret') : t('Change webhook ID') }}</button>
                </p>
                <form v-if="rotating === a.id" class="cx-settings-fields" @submit.prevent="rotate(a)">
                    <label class="cx-field"><span>{{ a.gateway === 'stripe' ? t('New signing secret (whsec_…)') : t('New webhook ID') }}</span>
                        <input v-model.trim="rotateForm.value" type="password" autocomplete="off" required /></label>
                    <small class="cx-hint">{{ t('The previous one keeps working for 24 hours, so no delivery is lost while you switch.') }}</small>
                    <small v-if="rotateForm.errors.value" class="cx-error">{{ rotateForm.errors.value }}</small>
                    <div><button class="cx-btn is-primary" :disabled="rotateForm.processing">{{ t('Save') }}</button></div>
                </form>
                <p class="cx-hint">
                    {{ t('Last connection test') }}: {{ a.lastTestAt ? (a.lastTestOk ? t('OK') : t('Failed')) + ' · ' + new Date(a.lastTestAt).toLocaleString() : t('never') }}
                    <template v-if="a.merchantRef"> · {{ t('Account') }} {{ a.merchantRef }}</template>
                    · {{ t(':n currencies', { n: a.currencies.length }) }}<template v-if="values.commerce_currency && !a.currencies.includes(values.commerce_currency)"> · <strong class="cx-error">{{ t('Does not support the shop currency') }}</strong></template>
                </p>
                <div class="cx-settings-actions">
                    <button type="button" class="cx-btn" @click="testGateway(a)">{{ t('Test connection') }}</button>
                    <button type="button" class="cx-btn" @click="toggleGateway(a)">{{ a.enabled ? t('Disable') : t('Enable') }}</button>
                </div>
            </div>
            <form v-if="addable.length" class="cx-settings-fields" @submit.prevent="addGateway">
                <label class="cx-field"><span>{{ t('Gateway') }}</span>
                    <select v-model="gatewayForm.gateway"><option v-for="g in addable" :key="g" :value="g">{{ t(gatewayNames[g] ?? g) }}</option></select>
                    <small v-if="gatewayForm.errors.gateway" class="cx-error">{{ gatewayForm.errors.gateway }}</small>
                </label>
                <label class="cx-field"><span>{{ t('Label') }}</span><input v-model="gatewayForm.label" required maxlength="100"></label>
                <template v-if="gatewayForm.gateway === 'stripe'">
                    <label class="cx-field"><span>{{ t('Secret key (test mode)') }}</span>
                        <input v-model="gatewayForm.secret_key" type="password" autocomplete="off" required maxlength="255" placeholder="sk_test_…">
                        <small class="cx-hint">{{ t('Stripe Dashboard → Developers → API keys, with "Test mode" on. Live keys are refused.') }}</small>
                        <small v-if="gatewayForm.errors.secret_key" class="cx-error">{{ gatewayForm.errors.secret_key }}</small></label>
                    <label class="cx-field"><span>{{ t('Webhook signing secret') }}</span>
                        <input v-model="gatewayForm.webhook_secret" type="password" autocomplete="off" required maxlength="255" placeholder="whsec_…">
                        <small class="cx-hint">{{ t('Add the webhook URL shown after saving in Stripe → Developers → Webhooks, then paste its signing secret here.') }}</small>
                        <small v-if="gatewayForm.errors.webhook_secret" class="cx-error">{{ gatewayForm.errors.webhook_secret }}</small></label>
                </template>
                <template v-if="gatewayForm.gateway === 'paypal'">
                    <label class="cx-field"><span>{{ t('Client ID (sandbox)') }}</span><input v-model="gatewayForm.client_id" autocomplete="off" required maxlength="255">
                        <small v-if="gatewayForm.errors.client_id" class="cx-error">{{ gatewayForm.errors.client_id }}</small></label>
                    <label class="cx-field"><span>{{ t('Client secret (sandbox)') }}</span><input v-model="gatewayForm.client_secret" type="password" autocomplete="off" required maxlength="255">
                        <small v-if="gatewayForm.errors.client_secret" class="cx-error">{{ gatewayForm.errors.client_secret }}</small></label>
                    <label class="cx-field"><span>{{ t('Webhook ID') }}</span><input v-model="gatewayForm.webhook_id" autocomplete="off" required maxlength="64">
                        <small class="cx-hint">{{ t('PayPal Developer → Apps & Credentials (Sandbox) → your app → Webhooks. Add the webhook URL shown after saving and paste its ID here.') }}</small>
                        <small v-if="gatewayForm.errors.webhook_id" class="cx-error">{{ gatewayForm.errors.webhook_id }}</small></label>
                </template>
                <div class="cx-settings-actions"><button class="cx-btn is-primary" :disabled="gatewayForm.processing">{{ t('Add gateway') }}</button></div>
            </form>
        </Panel>

        <Panel v-if="testPurchaseAvailable" :title="t('Isolated test purchase')" :description="t('Simulate a FakeGateway payment without creating an order, receipt or member access.')">
            <form class="cx-settings-fields" @submit.prevent="testPurchase">
                <label class="cx-field">
                    <span>{{ t('Expected outcome') }}</span>
                    <select v-model="testPurchaseForm.outcome">
                        <option value="succeeded">{{ t('Succeeded') }}</option>
                        <option value="failed">{{ t('Failed') }}</option>
                        <option value="canceled">{{ t('Canceled') }}</option>
                    </select>
                </label>
                <small v-if="testPurchaseForm.errors.outcome" class="cx-error">{{ testPurchaseForm.errors.outcome }}</small>
                <div><button class="cx-btn" :disabled="testPurchaseForm.processing">{{ t('Run test purchase') }}</button></div>
            </form>
        </Panel>

        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="asking = false" />
    </AppShell>
</template>
