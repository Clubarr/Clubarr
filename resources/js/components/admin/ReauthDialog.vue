<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { t } from '../../support/i18n.js';
import ConfirmDialog from './ConfirmDialog.vue';

// Asks for the password (or the 2FA code) before a sensitive action. The server
// enforces the same ten-minute window; this only asks before the request.
const props = defineProps({ open: Boolean, url: String, twoFactor: Boolean });
const emit = defineEmits(['confirmed', 'close']);
const form = useForm({ password: '', code: '' });
const input = ref(null);
watch(() => props.open, open => { if (open) { form.reset(); form.clearErrors(); setTimeout(() => input.value?.focus(), 50); } });

function confirm() {
    form.post(props.url, { preserveScroll: true, preserveState: true, onSuccess: () => { form.reset(); emit('confirmed'); } });
}
</script>

<template>
    <ConfirmDialog :open="open" :title="t('Confirm it is you')" :confirm-label="t('Confirm')" :busy="form.processing" @confirm="confirm" @close="emit('close')">
        <p class="cx-hint">{{ t('This change needs a fresh confirmation. It stays valid for ten minutes.') }}</p>
        <label v-if="twoFactor" class="cx-field">
            <span>{{ t('Authentication code') }}</span>
            <input ref="input" v-model="form.code" inputmode="numeric" autocomplete="one-time-code" required maxlength="64">
            <small v-if="form.errors.code" class="cx-error">{{ form.errors.code }}</small>
        </label>
        <label v-else class="cx-field">
            <span>{{ t('Password') }}</span>
            <input ref="input" v-model="form.password" type="password" autocomplete="current-password" required maxlength="500">
            <small v-if="form.errors.password" class="cx-error">{{ form.errors.password }}</small>
        </label>
    </ConfirmDialog>
</template>
