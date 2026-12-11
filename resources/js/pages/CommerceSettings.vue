<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { ArrowRight, CreditCard, FileText, Package, Settings, Store, TestTube2 } from 'lucide-vue-next';
import { t } from '../support/i18n.js';
import { copyInvitationLink } from '../support/clipboard.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    section: { type: String, default: 'general' }, setupLinks: { type: Object, default: () => ({}) },
    setupStatus: { type: Object, default: () => ({}) }, nextSetupKey: String,
    storefrontUrl: String, mode: String, obligations: Array, values: Object, currencies: Array, currencyLocked: Boolean, gateways: Array, availableGateways: Array, reauthenticated: Boolean, testPurchaseAvailable: Boolean, saveUrl: String, reauthUrl: String, usesTwoFactor: Boolean,
});
const page = usePage();
const form = useForm({ ...props.values });
const asking = ref(false);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);

const modes = {
    off: ['Off', 'Commerce has never been turned on. Nothing is sold and members see nothing.'],
    active: ['Active', 'The storefront is requested open. Check the storefront readiness before inviting members.'],
    storefront_closed: ['Storefront closed', 'No new purchases. Existing orders, renewals, refunds and documents are still handled.'],
    disabled: ['Turned off', 'Commerce is off. Earlier documents stay available.'],
};
const status = computed(() => modes[props.mode] ?? modes.off);
const sectionTitle = computed(() => props.section === 'gateways' ? 'Payment gateways' : 'General settings');
const setupSteps = [
    { key: 'commerce-settings', title: 'General settings', detail: 'Enable Commerce and choose a currency.', icon: Settings },
    { key: 'commerce-gateways', title: 'Payment gateways', detail: 'Connect and verify your payment providers.', icon: CreditCard },
    { key: 'commerce-legal', title: 'Legal pages', detail: 'Choose terms, privacy and refund policies.', icon: FileText },
    { key: 'commerce-tax', title: 'Tax settings', detail: 'Configure tax rates.', icon: FileText },
    { key: 'commerce-documents', title: 'Seller & documents', detail: 'Configure seller details and document numbering.', icon: FileText },
    { key: 'commerce-products', title: 'Products', detail: 'Create products, prices and access periods.', icon: Package },
    { key: 'commerce-capacity', title: 'Capacity', detail: 'Set availability limits for products.', icon: Package },
    { key: 'commerce-test-center', title: 'Test Center', detail: 'Verify sandbox payments before release.', icon: TestTube2 },
    { key: 'commerce-storefront', title: 'Storefront', detail: 'Review readiness and preview the shop.', icon: Store },
];
const steps = computed(() => setupSteps.filter(step => props.setupLinks[step.key]));
const nextStep = computed(() => steps.value.find(step => step.key === props.nextSetupKey));
const requiredSteps = computed(() => steps.value.filter(step => ['configured', 'missing'].includes(props.setupStatus[step.key])));
const configuredCount = computed(() => requiredSteps.value.filter(step => props.setupStatus[step.key] === 'configured').length);
const setupBadge = state => ({ configured: ['ok', 'Configured'], missing: ['warn', 'Needs setup'], review: ['info', 'Manual review'] }[state] ?? ['off', 'Not checked']);
const addOpen = ref(false);
const detailsOpen = ref(null);
const copyResult = ref(null);
const webhookInput = ref(null);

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
watch(addable, choices => { if (!choices.includes(gatewayForm.gateway)) gatewayForm.gateway = choices[0] ?? ''; }, { immediate: true });
watch(() => gatewayForm.gateway, () => gatewayForm.reset('secret_key', 'webhook_secret', 'client_id', 'client_secret', 'webhook_id'));
watch(() => props.section, () => { addOpen.value = false; detailsOpen.value = null; rotating.value = null; gatewayForm.clearErrors(); gatewayForm.reset('label', 'secret_key', 'webhook_secret', 'client_id', 'client_secret', 'webhook_id'); rotateForm.reset(); });
function addGateway() { guarded(() => gatewayForm.post('/admin/commerce/gateways', { preserveScroll: true, onSuccess: () => { addOpen.value = false; gatewayForm.reset('label', 'secret_key', 'webhook_secret', 'client_id', 'client_secret', 'webhook_id'); } })); }
function testGateway(a) { router.post(`/admin/commerce/gateways/${a.id}/test`, {}, { preserveScroll: true }); }
function toggleGateway(a) { guarded(() => router.post(`/admin/commerce/gateways/${a.id}/enabled`, { enabled: !a.enabled }, { preserveScroll: true })); }
async function copy(account) {
    const id = account.id;
    const input = Array.isArray(webhookInput.value) ? webhookInput.value[0] : webhookInput.value;
    const ok = await copyInvitationLink(account.webhookUrl, input);
    if (detailsOpen.value === id) copyResult.value = ok ? 'copied' : 'manual';
}
// Rotation: the previous secret (or PayPal webhook id) keeps verifying for 24 hours.
const rotating = ref(null);
const rotateForm = useForm({ value: '' });
function rotate(a) { guarded(() => rotateForm.post(`/admin/commerce/gateways/${a.id}/webhook-secret`, { preserveScroll: true, onSuccess: () => { rotating.value = null; rotateForm.reset(); } })); }
</script>

<template>
    <AppShell :title="t(sectionTitle)" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t(sectionTitle)" :description="t(section === 'gateways' ? 'Configure sandbox payment accounts in one place.' : 'Configure your shop in the following order.')">
            <Link v-if="storefrontUrl" :href="storefrontUrl" class="cx-btn">{{ t('Storefront') }}</Link>
        </PageHeader>
        <Notice />
        <p v-if="page.flash.problem" class="cx-error" role="alert">{{ page.flash.problem }}</p>
        <p v-if="page.props.errors?.enabled" class="cx-error" role="alert">{{ page.props.errors.enabled }}</p>

        <nav class="commerce-settings-nav" :aria-label="t('Commerce setup')">
            <Link v-if="setupLinks['commerce-settings']" :href="setupLinks['commerce-settings']" :aria-current="section === 'general' ? 'page' : undefined" class="cx-btn">{{ t('General settings') }}</Link>
            <Link v-if="setupLinks['commerce-gateways']" :href="setupLinks['commerce-gateways']" :aria-current="section === 'gateways' ? 'page' : undefined" class="cx-btn">{{ t('Payment gateways') }}</Link>
            <Link v-for="step in steps.filter(s => ['commerce-tax', 'commerce-legal', 'commerce-documents'].includes(s.key))" :key="step.key" :href="setupLinks[step.key]" class="cx-btn">{{ t(step.title) }}</Link>
        </nav>

        <template v-if="section === 'general'">
        <Panel :title="t('Status')">
            <p><strong class="cx-badge" :data-mode="mode">{{ t(status[0]) }}</strong> {{ t(status[1]) }}</p>
            <ul v-if="obligations.length" class="cx-list">
                <li v-for="item in obligations" :key="item">{{ item }}</li>
            </ul>
        </Panel>

        <form id="commerce-general-form" class="cx-settings-layout" @submit.prevent="save">
            <Panel :title="t('General & storefront')" :description="t('Start here, then configure the payment providers and product catalogue.')">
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

        <Panel :title="t('Setup checklist')" :description="t('Configuration is not release approval. Sandbox testing and legal review are separate.')">
            <div v-if="requiredSteps.length" class="commerce-progress">
                <strong>{{ t(':done of :total configuration checks complete', { done: configuredCount, total: requiredSteps.length }) }}</strong>
                <progress :value="configuredCount" :max="requiredSteps.length" :aria-label="t('Configuration progress')" />
            </div>
            <div v-if="nextStep" class="commerce-next">
                <span><small>{{ t('Next recommended step') }}</small><strong>{{ t(nextStep.title) }}</strong></span>
                <a v-if="nextStep.key === 'commerce-settings'" href="#commerce-general-form" class="cx-btn is-primary">{{ t('Continue setup') }}</a>
                <Link v-else :href="setupLinks[nextStep.key]" class="cx-btn is-primary">{{ t('Continue setup') }} <ArrowRight :size="16" aria-hidden="true" /></Link>
            </div>
            <ol class="commerce-setup-list">
                <li v-for="(step, index) in steps" :key="step.key">
                    <Link :href="setupLinks[step.key]" class="commerce-setup-card">
                        <span class="commerce-setup-number">{{ index + 1 }}</span>
                        <component :is="step.icon" :size="20" aria-hidden="true" />
                        <span class="commerce-setup-text"><strong>{{ t(step.title) }}</strong><small>{{ t(step.detail) }}</small><StatusBadge :status="setupBadge(setupStatus[step.key])[0]" :label="t(setupBadge(setupStatus[step.key])[1])" /></span>
                        <ArrowRight :size="18" aria-hidden="true" />
                    </Link>
                </li>
            </ol>
        </Panel>
        </template>

        <template v-else>
        <Panel :title="t('Payment gateways')" :description="t('Payment accounts in sandbox mode. Stripe accepts test-mode keys only and PayPal the sandbox only; checkout through them opens when delivery supports it.')">
            <p v-if="!gateways.length && !availableGateways.length" class="cx-hint">{{ t('No gateway can be added on this installation yet.') }}</p>
            <article v-for="a in gateways" :key="a.id" class="commerce-gateway-card">
                <p>
                    <strong>{{ a.label }}</strong> · {{ t(gatewayNames[a.gateway] ?? a.gateway) }} · {{ t(a.environment) }}
                    · <span class="cx-badge">{{ a.enabled ? t('Enabled') : t('Disabled') }}</span>
                </p>
                <button type="button" class="cx-btn" :aria-expanded="detailsOpen === a.id" :aria-controls="'gateway-details-' + a.id" @click="detailsOpen = detailsOpen === a.id ? null : a.id; rotating = null; rotateForm.reset(); copyResult = null">{{ t('Webhook settings') }}</button>
                <div v-if="detailsOpen === a.id" :id="'gateway-details-' + a.id" class="cx-settings-fields">
                <p class="cx-hint commerce-webhook">
                    <label class="cx-field"><span>{{ t('Webhook URL') }}</span><input ref="webhookInput" :value="a.webhookUrl" readonly /></label>
                    <button type="button" class="cx-btn" @click="copy(a)">{{ t('Copy') }}</button>
                    <small v-if="copyResult" role="status">{{ copyResult === 'copied' ? t('Copied') : t('Copy the selected link manually.') }}</small>
                    <button v-if="a.gateway === 'stripe' || a.gateway === 'paypal'" type="button" class="cx-btn" @click="rotating = rotating === a.id ? null : a.id">{{ a.gateway === 'stripe' ? t('Change signing secret') : t('Change webhook ID') }}</button>
                </p>
                <form v-if="rotating === a.id" class="cx-settings-fields" @submit.prevent="rotate(a)">
                    <label class="cx-field"><span>{{ a.gateway === 'stripe' ? t('New signing secret (whsec_…)') : t('New webhook ID') }}</span>
                        <input v-model.trim="rotateForm.value" type="password" autocomplete="off" required /></label>
                    <small class="cx-hint">{{ t('The previous one keeps working for 24 hours, so no delivery is lost while you switch.') }}</small>
                    <small v-if="rotateForm.errors.value" class="cx-error">{{ rotateForm.errors.value }}</small>
                    <div><button class="cx-btn is-primary" :disabled="rotateForm.processing">{{ t('Save') }}</button></div>
                </form>
                </div>
                <p class="cx-hint">
                    {{ t('Last connection test') }}: {{ a.lastTestAt ? (a.lastTestOk ? t('OK') : t('Failed')) + ' · ' + new Date(a.lastTestAt).toLocaleString() : t('never') }}
                    <template v-if="a.merchantRef"> · {{ t('Account') }} {{ a.merchantRef }}</template>
                    · {{ t(':n currencies', { n: a.currencies.length }) }}<template v-if="values.commerce_currency && !a.currencies.includes(values.commerce_currency)"> · <strong class="cx-error">{{ t('Does not support the shop currency') }}</strong></template>
                </p>
                <div class="cx-settings-actions">
                    <button type="button" class="cx-btn" @click="testGateway(a)">{{ t('Test connection') }}</button>
                    <button type="button" class="cx-btn" @click="toggleGateway(a)">{{ a.enabled ? t('Disable') : t('Enable') }}</button>
                </div>
            </article>
            <button v-if="addable.length && !addOpen" type="button" class="cx-btn is-primary" @click="addOpen = true">{{ t('Add gateway') }}</button>
            <form v-if="addable.length && addOpen" class="cx-settings-fields commerce-gateway-card" @submit.prevent="addGateway">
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
                <div class="cx-settings-actions">
                    <button type="button" class="cx-btn" :disabled="gatewayForm.processing" @click="addOpen = false; gatewayForm.reset('label', 'secret_key', 'webhook_secret', 'client_id', 'client_secret', 'webhook_id'); gatewayForm.clearErrors()">{{ t('Cancel') }}</button>
                    <button class="cx-btn is-primary" :disabled="gatewayForm.processing">{{ t('Add gateway') }}</button>
                </div>
            </form>
        </Panel>

        <Panel v-if="setupLinks['commerce-test-center']" :title="t('Test Center')" :description="t('Run isolated payment diagnostics with an existing product. No live payments.')">
            <Link :href="setupLinks['commerce-test-center']" class="cx-btn">{{ t('Open Test Center') }}</Link>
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

        </template>

        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="asking = false" />
    </AppShell>
</template>

<style scoped>
.commerce-progress { display: grid; gap: .5rem; margin-block: .5rem 1rem; }
.commerce-progress progress { width: 100%; accent-color: var(--cx-accent); }
.commerce-next { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .8rem; border: 1px solid var(--cx-line); border-radius: .65rem; padding: 1rem; margin-block: 0 1rem; }
.commerce-next > span { display: grid; gap: .25rem; }
.commerce-setup-text .cx-status { justify-self: start; }
.commerce-settings-nav { display: flex; flex-wrap: wrap; gap: .5rem; }
.commerce-settings-nav [aria-current="page"] { color: var(--cx-text); border-color: var(--cx-accent); }
.commerce-setup-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: .65rem; list-style: none; padding: 0; margin: 0; }
.commerce-setup-card { display: flex; align-items: center; gap: .75rem; min-width: 0; min-height: 4.5rem; border: 1px solid var(--cx-line); border-radius: .65rem; padding: .8rem; color: inherit; text-decoration: none; }
.commerce-setup-card:hover { border-color: var(--cx-accent); }
.commerce-setup-card > svg { flex-shrink: 0; }
.commerce-setup-number { font-variant-numeric: tabular-nums; opacity: .7; }
.commerce-setup-text { display: grid; gap: .25rem; flex: 1; min-width: 0; overflow-wrap: anywhere; }
.commerce-setup-text small { font-size: .82rem; opacity: .8; }
.commerce-gateway-card { display: grid; gap: .8rem; padding: 1rem; border: 1px solid var(--cx-line); border-radius: .65rem; margin-block: .8rem; min-width: 0; }
.commerce-gateway-card p { margin: 0; }
.commerce-webhook code { overflow-wrap: anywhere; }
.commerce-gateway-card > .cx-btn { justify-self: start; }
</style>
