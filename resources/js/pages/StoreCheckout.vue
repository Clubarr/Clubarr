<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import BillingProfileForm from '../components/member/BillingProfileForm.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    product: Object, priceId: String, subtotal: String, total: String, currency: String, tax: String, taxMode: String, taxKnown: Boolean, taxLabel: String, countries: Array,
    needsProfile: Boolean, profile: Object, documents: Array, legalReady: Boolean, requestKey: String, canBuy: Boolean, purchaseBlockReason: String, testCenterUrl: String,
    promotionsAvailable: { type: Boolean, default: false },
    hostedSandboxAccounts: { type: Array, default: () => [] },
});
const page = usePage();
const accepted = useForm({ accepted: {}, request_key: props.requestKey, promotion_code: '', claim_without_payment: false, sandbox_account: '' });
// Promotion code: a server preview (nothing reserved); the code is applied for real when the order is created.
const promo = ref({ code: '', applied: null, error: '', busy: false });
const promotionInput = ref(null);
const removePromotionButton = ref(null);
const promotionError = computed(() => promo.value.error || accepted.errors.promotion_code);

async function applyCode() {
    if (promo.value.busy || accepted.processing || promo.value.code.length < 3) return;
    promo.value.error = '';
    accepted.clearErrors('promotion_code');
    promo.value.busy = true;
    try {
        const response = await fetch(`/store/checkout/${props.priceId}/promotion`, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify({ code: promo.value.code }),
        });
        const result = await response.json();
        if (!response.ok) {
            promo.value.error = result.message ?? t('This code is not valid.');
        } else {
            promo.value.applied = result;
            accepted.promotion_code = result.code;
            accepted.claim_without_payment = result.claimWithoutPayment === true;
            if (accepted.claim_without_payment) accepted.sandbox_account = '';
        }
    } catch {
        promo.value.error = t('Could not connect. Check your connection and try again.');
    } finally {
        promo.value.busy = false;
    }
    await nextTick();
    (promotionError.value ? promotionInput : removePromotionButton).value?.focus();
}

async function removeCode() {
    promo.value = { code: '', applied: null, error: '', busy: false };
    accepted.promotion_code = '';
    accepted.claim_without_payment = false;
    accepted.clearErrors('promotion_code');
    await nextTick();
    promotionInput.value?.focus();
}

const shownTotal = computed(() => promo.value.applied?.total ?? props.total);
const shownSubtotal = computed(() => promo.value.applied?.subtotal ?? props.subtotal);
const shownTax = computed(() => promo.value.applied ? promo.value.applied.tax : props.tax);
const allAccepted = computed(() => props.documents.every(d => accepted.accepted[d.document]));

function toggle(doc, on) { accepted.accepted = { ...accepted.accepted, [doc.document]: on ? doc.hash : undefined }; }
function pay() {
    if (!props.canBuy || accepted.processing || promo.value.busy) return;
    accepted.transform(data => ({ ...data, sandbox_account: data.sandbox_account || null, accepted: Object.fromEntries(Object.entries(data.accepted).filter(([, v]) => v)) }))
        .post(`/store/checkout/${props.priceId}`, {
            preserveScroll: true,
            onError: async errors => {
                if (!errors.promotion_code) return;
                promo.value.applied = null;
                accepted.promotion_code = '';
                accepted.claim_without_payment = false;
                await nextTick();
                promotionInput.value?.focus();
            },
        });
}
</script>

<template>
    <AppShell :title="t('Checkout')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head"><div class="mx-head-text"><h1>{{ product.name }}</h1><p v-if="product.description">{{ product.description }}</p></div></header>
        <MxNotice v-if="page.flash?.status" tone="ok" :title="page.flash.status" role="status" />
        <MxNotice v-if="!canBuy" tone="warn" :title="purchaseBlockReason" />
        <div v-if="testCenterUrl" class="mx-head-actions"><Link class="mx-btn mx-btn-primary" :href="testCenterUrl">{{ t('Test Center') }}</Link></div>

        <div class="co-grid">
            <div class="co-main">
        <MxSection :title="t('Billing details')" :intro="needsProfile ? t('Complete your billing details to continue.') : t('Used on your receipt. Changing the country updates the tax.')">
            <BillingProfileForm :profile="profile" :countries="countries" />
        </MxSection>

        <MxSection :title="t('Terms')">
            <p v-if="!legalReady" class="mx-error">{{ t('The shop is not ready: its terms are not published yet.') }}</p>
            <div v-for="doc in documents" :key="doc.document" class="co-consent">
                <label class="co-consent-label">
                    <input type="checkbox" :checked="!!accepted.accepted[doc.document]" @change="toggle(doc, $event.target.checked)">
                    <span>{{ t('I accept :document', { document: doc.title }) }}</span>
                </label>
                <a class="mx-link co-consent-link" :href="`/p/${doc.slug}`" target="_blank" rel="noopener">{{ t('Read :document (opens in a new tab)', { document: doc.title }) }}</a>
            </div>
        </MxSection>

            </div>
            <aside class="co-side">
        <MxSection :title="t('Summary')">
                <dl class="mx-facts">
                    <div v-if="product.access_days"><dt>{{ t('Access') }}</dt><dd>{{ t(':n days', { n: product.access_days }) }}</dd></div>
                    <div v-if="shownTax !== null"><dt>{{ t('Price') }}</dt><dd>{{ shownSubtotal }} {{ currency }}</dd></div>
                    <div><dt>{{ taxLabel ?? t('Tax') }}</dt><dd>{{ shownTax !== null ? `${shownTax} ${currency}` : (taxMode === 'inclusive' ? t('Included in the price') : (taxMode === 'none' ? t('None') : t('Calculated from your billing country'))) }}</dd></div>
                    <div v-if="promo.applied"><dt>{{ t('Discount (:code)', { code: promo.applied.code }) }}</dt><dd>−{{ promo.applied.discount }} {{ currency }}</dd></div>
                    <div><dt>{{ t('Total') }}</dt><dd><strong>{{ shownTotal }} {{ currency }}</strong></dd></div>
                </dl>
                <form v-if="promotionsAvailable && !promo.applied" class="co-code" @submit.prevent="applyCode">
                    <label class="mx-field"><span>{{ t('Discount code') }}</span>
                        <input ref="promotionInput" name="promotion_code" v-model.trim="promo.code" maxlength="40" autocomplete="off" autocapitalize="characters"
                            :readonly="promo.busy || accepted.processing" :aria-invalid="!!promotionError"
                            :aria-describedby="promotionError ? 'co-code-error' : undefined" /></label>
                    <button class="mx-btn mx-btn-small" :disabled="promo.busy || accepted.processing || promo.code.length < 3">{{ t('Apply') }}</button>
                </form>
                <div v-if="promo.applied" class="mx-hint">
                    <span role="status">{{ t('Code :code applied.', { code: promo.applied.code }) }}</span>
                    <button ref="removePromotionButton" type="button" class="mx-btn mx-btn-small" :disabled="accepted.processing" @click="removeCode">{{ t('Remove') }}</button>
                </div>
                <p v-if="promotionError" id="co-code-error" class="mx-error" role="alert">{{ promotionError }}</p>
                <p v-if="taxMode === 'exclusive' && !taxKnown && !needsProfile" class="mx-error" role="alert">{{ t('Tax cannot be calculated for your billing country. Contact staff before buying.') }}</p>
            </MxSection>
        <div v-if="hostedSandboxAccounts.length && !accepted.claim_without_payment" class="mx-card">
            <label class="mx-field"><span>{{ t('Sandbox payment gateway') }}</span>
                <select v-model="accepted.sandbox_account" :disabled="accepted.processing">
                    <option value="">{{ t('FakeGateway') }}</option>
                    <option v-for="account in hostedSandboxAccounts" :key="account.id" :value="account.id">{{ account.gateway === 'paypal' ? 'PayPal' : 'Stripe' }} · {{ account.label }}</option>
                </select>
            </label>
            <p class="mx-hint">{{ t('Only the configured test member can use hosted sandbox checkout. No real money is charged.') }}</p>
        </div>
        <p v-if="accepted.errors.checkout" class="mx-error" role="alert">{{ accepted.errors.checkout }}</p>
        <div class="mx-head-actions">
            <Link class="mx-btn" href="/store">{{ t('Back') }}</Link>
            <button type="button" class="mx-btn mx-btn-primary" :disabled="!canBuy || needsProfile || !legalReady || !allAccepted || (taxMode === 'exclusive' && !taxKnown) || accepted.processing || promo.busy" @click="pay">{{ accepted.claim_without_payment ? t('Claim without payment') : t('Pay :amount', { amount: `${shownTotal} ${currency}` }) }}</button>
        </div>
            </aside>
        </div>
    </AppShell>
</template>

<style scoped>
.co-code { display: flex; align-items: end; gap: .5rem; margin-top: .75rem; }
.co-code .mx-field { flex: 1; }
.co-grid { display: grid; gap: 1rem; }
.co-consent { display: flex; flex-wrap: wrap; align-items: start; column-gap: 1.25rem; line-height: 1.4; overflow-wrap: anywhere; }
.co-consent-label, .co-consent-link { display: flex; align-items: center; min-height: 2.75rem; }
.co-consent-label { gap: .6rem; cursor: pointer; }
.co-consent input { flex: none; width: 1.1rem; height: 1.1rem; margin-top: .1rem; accent-color: var(--mx-accent); }
.co-main { display: grid; gap: 1rem; min-width: 0; }
.co-side { display: grid; gap: .75rem; align-content: start; }
@media (min-width: 64rem) {
    .co-grid { grid-template-columns: minmax(0, 1fr) minmax(18rem, 22rem); align-items: start; }
    .co-side { position: sticky; top: 1rem; }
}
</style>
