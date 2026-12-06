<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ claim: Object, signedIn: Boolean });
const form = useForm({ name: props.claim?.username ?? '', email: '', password: '', password_confirmation: '' });

function submit() {
    form.post(props.claim.storeUrl, { onError: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <PublicShell :title="claim ? t('Link your media account') : t('This link can’t be used')">
        <p v-if="!claim" class="mx-muted">{{ t('It has already been used, has expired, or is invalid. Ask the person who sent it for a new link.') }}</p>
        <template v-else>
            <p>{{ t('Link :username on :server to your Clubarr account.', { username: claim.username, server: claim.server }) }}</p>
            <form class="mx-form" @submit.prevent="submit">
                <template v-if="!signedIn">
                    <div class="mx-field">
                        <label for="claim-name">{{ t('Your name') }}</label>
                        <input id="claim-name" v-model.trim="form.name" class="mx-input" maxlength="100" autocomplete="name" required>
                    </div>
                    <div class="mx-field">
                        <label for="claim-email">{{ t('Email') }}</label>
                        <input id="claim-email" v-model.trim="form.email" class="mx-input" type="email" maxlength="190" autocomplete="email" required>
                    </div>
                    <div class="mx-field">
                        <label for="claim-password">{{ t('Clubarr password') }}</label>
                        <input id="claim-password" v-model="form.password" class="mx-input" type="password" minlength="10" autocomplete="new-password" required>
                    </div>
                    <div class="mx-field">
                        <label for="claim-confirmation">{{ t('Confirm password') }}</label>
                        <input id="claim-confirmation" v-model="form.password_confirmation" class="mx-input" type="password" minlength="10" autocomplete="new-password" required>
                        <p class="mx-hint">{{ t('Your existing media server password stays the same.') }}</p>
                    </div>
                </template>
                <ul v-if="form.hasErrors" class="mx-error claim-errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <button class="mx-btn mx-btn-primary" :disabled="form.processing">{{ signedIn ? t('Add to my account') : t('Create my account') }}</button>
            </form>
            <p v-if="!signedIn" class="mx-muted">{{ t('Already a member?') }} <a class="mx-link" href="/login">{{ t('Sign in') }}</a>{{ t(', then reopen this link.') }}</p>
        </template>
    </PublicShell>
</template>

<style scoped>
.claim-errors { margin: 0; padding-left: 1.1rem; }
</style>
