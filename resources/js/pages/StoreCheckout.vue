<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import BillingProfileForm from '../components/member/BillingProfileForm.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    product: Object, priceId: String, subtotal: String, total: String, currency: String, tax: String, taxMode: String, taxKnown: Boolean, taxLabel: String, countries: Array,
    needsProfile: Boolean, profile: Object, documents: Array, legalReady: Boolean, requestKey: String, canBuy: Boolean, purchaseBlockReason: String,
});
const page = usePage();
const accepted = useForm({ accepted: {}, request_key: props.requestKey });
const allAccepted = computed(() => props.documents.every(d => accepted.accepted[d.document]));

function toggle(doc, on) { accepted.accepted = { ...accepted.accepted, [doc.document]: on ? doc.hash : undefined }; }
function pay() {
    if (!props.canBuy || accepted.processing) return;
    accepted.transform(data => ({ ...data, accepted: Object.fromEntries(Object.entries(data.accepted).filter(([, v]) => v)) }))
        .post(`/store/checkout/${props.priceId}`, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="t('Checkout')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head"><div class="mx-head-text"><h1>{{ product.name }}</h1><p v-if="product.description">{{ product.description }}</p></div></header>
        <MxNotice v-if="page.flash?.status" tone="ok" :title="page.flash.status" role="status" />
        <MxNotice v-if="!canBuy" tone="warn" :title="purchaseBlockReason" />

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
                    <div v-if="tax !== null"><dt>{{ t('Price') }}</dt><dd>{{ subtotal }} {{ currency }}</dd></div>
                    <div><dt>{{ taxLabel ?? t('Tax') }}</dt><dd>{{ tax !== null ? `${tax} ${currency}` : (taxMode === 'inclusive' ? t('Included in the price') : (taxMode === 'none' ? t('None') : t('Calculated from your billing country'))) }}</dd></div>
                    <div><dt>{{ t('Total') }}</dt><dd><strong>{{ total }} {{ currency }}</strong></dd></div>
                </dl>
                <p v-if="taxMode === 'exclusive' && !taxKnown && !needsProfile" class="mx-error" role="alert">{{ t('Tax cannot be calculated for your billing country. Contact staff before buying.') }}</p>
            </MxSection>
        <p v-if="accepted.errors.checkout" class="mx-error" role="alert">{{ accepted.errors.checkout }}</p>
        <div class="mx-head-actions">
            <Link class="mx-btn" href="/store">{{ t('Back') }}</Link>
            <button type="button" class="mx-btn mx-btn-primary" :disabled="!canBuy || needsProfile || !legalReady || !allAccepted || (taxMode === 'exclusive' && !taxKnown) || accepted.processing" @click="pay">{{ t('Pay :amount', { amount: `${total} ${currency}` }) }}</button>
        </div>
            </aside>
        </div>
    </AppShell>
</template>

<style scoped>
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
