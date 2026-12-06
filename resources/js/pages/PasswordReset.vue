<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import MxNotice from '../components/member/MxNotice.vue';
import PublicShell from '../components/PublicShell.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ storeUrl: String, loginUrl: String, resetting: Boolean });
const page = usePage();
const form = useForm(props.resetting ? { password: '', password_confirmation: '' } : { email: '' });

function submit() {
    form.post(props.storeUrl, { onError: () => { if (props.resetting) form.reset(); } });
}
</script>

<template>
    <PublicShell :title="resetting ? t('Choose a new password') : t('Reset your password')">
        <div aria-live="polite"><MxNotice v-if="page.flash.notice" tone="ok">{{ page.flash.notice }}</MxNotice></div>
        <form v-if="!page.flash.notice" class="mx-form" @submit.prevent="submit">
            <template v-if="resetting">
                <div class="mx-field">
                    <label for="reset-password">{{ t('New password') }}</label>
                    <input id="reset-password" v-model="form.password" class="mx-input" type="password" minlength="10" autocomplete="new-password" required>
                </div>
                <div class="mx-field">
                    <label for="reset-confirmation">{{ t('Confirm password') }}</label>
                    <input id="reset-confirmation" v-model="form.password_confirmation" class="mx-input" type="password" minlength="10" autocomplete="new-password" required>
                </div>
            </template>
            <div v-else class="mx-field">
                <label for="reset-email">{{ t('Email') }}</label>
                <input id="reset-email" v-model.trim="form.email" class="mx-input" type="email" maxlength="190" autocomplete="email" required>
            </div>
            <ul v-if="form.hasErrors" class="mx-error reset-errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            <button class="mx-btn mx-btn-primary" :disabled="form.processing">{{ resetting ? t('Save new password') : t('Send reset link') }}</button>
        </form>
        <p><Link class="mx-link" :href="loginUrl">{{ t('Back to sign-in') }}</Link></p>
    </PublicShell>
</template>

<style scoped>
.reset-errors { margin: 0; padding-left: 1.1rem; }
</style>
