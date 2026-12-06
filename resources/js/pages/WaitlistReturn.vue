<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';
import { t } from '../support/i18n.js';

defineProps({ storeUrl: String, server: String });
const form = useForm({});
</script>

<template>
    <PublicShell :title="t('Restore media access')">
        <p>{{ t('Accept your reserved place on :server using your existing Clubarr account.', { server }) }}</p>
        <form class="mx-form" @submit.prevent="form.post(storeUrl)">
            <p v-if="form.errors.restore" class="mx-error" role="alert">{{ form.errors.restore }}</p>
            <div><button type="submit" class="mx-btn mx-btn-primary" :disabled="form.processing">{{ t('Restore access') }}</button></div>
        </form>
    </PublicShell>
</template>
