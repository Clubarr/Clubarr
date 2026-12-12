<script setup>
import { useForm } from '@inertiajs/vue3';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, paymentRef: String, order: String, product: String, total: String, currency: String });
const form = useForm({ outcome: 'succeeded' });
function finish(outcome) { form.outcome = outcome; form.post(`/store/fake-pay/${props.paymentRef}`); }
</script>

<template>
    <AppShell :title="t('Test payment')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head"><div class="mx-head-text"><h1>{{ t('Test payment') }}</h1></div></header>
        <MxNotice tone="warn" :title="t('Test gateway: no real money moves. This page exists only on development installations.')" />
        <MxSection :title="product">
            <p><strong>{{ total }} {{ currency }}</strong></p>
            <div class="mx-head-actions">
                <button type="button" class="mx-btn mx-btn-primary" :disabled="form.processing" @click="finish('succeeded')">{{ t('Simulate a successful payment') }}</button>
                <button type="button" class="mx-btn mx-btn-danger" :disabled="form.processing" @click="finish('failed')">{{ t('Simulate a failed payment') }}</button>
                <button type="button" class="mx-btn mx-btn-quiet" :disabled="form.processing" @click="finish('canceled')">{{ t('Cancel') }}</button>
            </div>
        </MxSection>
    </AppShell>
</template>
