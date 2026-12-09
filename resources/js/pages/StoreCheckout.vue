<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    product: Object, priceId: String, total: String, currency: String, tax: String, taxMode: String, taxKnown: Boolean,
    needsProfile: Boolean, profile: Object, documents: Array, legalReady: Boolean, requestKey: String, canBuy: Boolean,
});
const page = usePage();
const profileForm = useForm({ name: props.profile?.name ?? '', company: props.profile?.company ?? '', country: props.profile?.country ?? '', vat_id: '' });
const accepted = useForm({ accepted: {}, request_key: props.requestKey });
const allAccepted = computed(() => props.documents.every(d => accepted.accepted[d.document]));

function saveProfile() { profileForm.post('/store/billing-profile', { preserveScroll: true }); }
function toggle(doc, on) { accepted.accepted = { ...accepted.accepted, [doc.document]: on ? doc.hash : undefined }; }
function pay() {
    accepted.transform(data => ({ ...data, accepted: Object.fromEntries(Object.entries(data.accepted).filter(([, v]) => v)) }))
        .post(`/store/checkout/${props.priceId}`, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="t('Checkout')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head"><div class="mx-head-text"><h1>{{ product.name }}</h1><p v-if="product.description">{{ product.description }}</p></div></header>
        <MxNotice v-if="page.flash?.status" tone="ok" :title="page.flash.status" role="status" />
        <MxNotice v-if="!canBuy" tone="warn" :title="t('Preview: staff accounts cannot buy. Use a member account to test a purchase.')" />

        <MxSection :title="t('Summary')">
            <dl class="mx-facts">
                <div><dt>{{ t('Total') }}</dt><dd><strong>{{ total }} {{ currency }}</strong></dd></div>
                <div v-if="product.access_days"><dt>{{ t('Access') }}</dt><dd>{{ t(':n days', { n: product.access_days }) }}</dd></div>
                <div><dt>{{ t('Tax') }}</dt><dd>{{ tax !== null ? `${tax} ${currency}` : (taxMode === 'inclusive' ? t('Included in the price') : (taxKnown ? t('None') : t('Calculated from your billing country'))) }}</dd></div>
            </dl>
        </MxSection>

        <MxSection :title="t('Billing details')" :intro="t('Used on your receipt. Only staff with permission can see them.')">
            <form class="mx-form" @submit.prevent="saveProfile">
                <label class="mx-field"><span>{{ t('Name') }}</span><input v-model="profileForm.name" class="mx-input" required maxlength="120" autocomplete="name"></label>
                <label class="mx-field"><span>{{ t('Company (optional)') }}</span><input v-model="profileForm.company" class="mx-input" maxlength="120" autocomplete="organization"></label>
                <label class="mx-field"><span>{{ t('Country (two letters, e.g. DK)') }}</span><input v-model="profileForm.country" class="mx-input" required minlength="2" maxlength="2" autocomplete="country"></label>
                <p v-for="(error, key) in profileForm.errors" :key="key" class="mx-error">{{ error }}</p>
                <button class="mx-btn" :disabled="profileForm.processing">{{ needsProfile ? t('Save billing details') : t('Update billing details') }}</button>
            </form>
        </MxSection>

        <MxSection :title="t('Terms')">
            <p v-if="!legalReady" class="mx-error">{{ t('The shop is not ready: its terms are not published yet.') }}</p>
            <label v-for="doc in documents" :key="doc.document" class="mx-field">
                <input type="checkbox" :checked="!!accepted.accepted[doc.document]" @change="toggle(doc, $event.target.checked)">
                {{ t('I accept the') }} <a :href="`/p/${doc.slug}`" target="_blank" rel="noopener">{{ doc.title }}</a>
            </label>
        </MxSection>

        <p v-if="accepted.errors.checkout" class="mx-error" role="alert">{{ accepted.errors.checkout }}</p>
        <div class="mx-head-actions">
            <Link class="mx-btn" href="/store">{{ t('Back') }}</Link>
            <button type="button" class="mx-btn mx-btn-primary" :disabled="!canBuy || needsProfile || !legalReady || !allAccepted || (taxMode === 'exclusive' && !taxKnown) || accepted.processing" @click="pay">{{ t('Continue to payment') }}</button>
        </div>
    </AppShell>
</template>
