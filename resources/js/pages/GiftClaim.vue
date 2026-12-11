<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ state: String, token: String, recipient: String, signedInAs: String, expiresAt: String });
const page = usePage();
const form = useForm({ name: '', password: '', password_confirmation: '' });
const base = () => `/claim/${props.token}`;
const register = () => form.post(`${base()}/register`, { onError: () => form.reset('password', 'password_confirmation') });
const resend = () => router.post(`${base()}/resend`, {}, { preserveScroll: true });
const claim = () => router.post(base());
const signOut = () => router.post('/logout', {}, { onSuccess: () => router.visit(base()) });
const until = () => (props.expiresAt ? new Date(props.expiresAt).toLocaleDateString() : '');
const titles = {
    invalid: 'This link can’t be used', claimed: 'This gift has been claimed', expired: 'This gift has expired',
    unavailable: 'This gift is not available right now',
    sign_in: 'You received a gift', verify: 'Confirm your email', wrong_account: 'Another account is signed in', ready: 'Your gift is ready',
};
</script>

<template>
    <PublicShell :title="t(titles[state] ?? titles.invalid)">
        <p v-if="page.flash?.status" class="mx-hint" role="status">{{ page.flash.status }}</p>
        <p v-if="page.props.errors?.claim" class="mx-error" role="alert">{{ page.props.errors.claim }}</p>

        <template v-if="state === 'invalid'">
            <p class="mx-muted">{{ t('Check that you opened the whole link from the gift mail. If it still does not work, ask the person who gave you the gift to contact the club.') }}</p>
        </template>
        <template v-else-if="state === 'claimed'">
            <p class="mx-muted">{{ t('It can only be used once. If that was you, sign in to use your access.') }}</p>
            <a class="mx-btn" href="/login">{{ t('Sign in') }}</a>
        </template>
        <template v-else-if="state === 'expired'">
            <p class="mx-muted">{{ t('Gifts can be claimed for a limited time. Ask the person who gave it to you to contact the club; staff can help.') }}</p>
        </template>

        <template v-else-if="state === 'unavailable'">
            <p class="mx-muted" role="status">{{ t('This purchase needs a payment review before access can be set up.') }}</p>
        </template>

        <template v-else-if="state === 'sign_in'">
            <p>{{ t('The gift was sent to :email. Use that address: sign in if you already have an account, or create one below.', { email: recipient }) }}</p>
            <p v-if="expiresAt" class="mx-hint">{{ t('Valid until :date', { date: until() }) }}</p>
            <a class="mx-btn mx-btn-primary" href="/login">{{ t('Sign in') }}</a>
            <form class="mx-form gc-form" @submit.prevent="register">
                <h2 class="gc-h">{{ t('Create an account') }}</h2>
                <p class="mx-hint">{{ t('Your email will be :email. You confirm it before the gift is claimed.', { email: recipient }) }}</p>
                <div class="mx-field"><label for="gc-name">{{ t('Your name') }}</label><input id="gc-name" v-model.trim="form.name" class="mx-input" maxlength="100" autocomplete="name" required></div>
                <div class="mx-field"><label for="gc-pass">{{ t('Clubarr password') }}</label><input id="gc-pass" v-model="form.password" class="mx-input" type="password" minlength="10" autocomplete="new-password" required></div>
                <div class="mx-field"><label for="gc-conf">{{ t('Confirm password') }}</label><input id="gc-conf" v-model="form.password_confirmation" class="mx-input" type="password" minlength="10" autocomplete="new-password" required></div>
                <ul v-if="form.hasErrors" class="mx-error gc-errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <button class="mx-btn mx-btn-primary" :disabled="form.processing">{{ t('Create my account') }}</button>
            </form>
        </template>

        <template v-else-if="state === 'verify'">
            <p>{{ t('We sent a confirmation link to :email. Open it to continue; the link works for one hour.', { email: signedInAs }) }}</p>
            <button type="button" class="mx-btn" @click="resend">{{ t('Send the link again') }}</button>
        </template>

        <template v-else-if="state === 'wrong_account'">
            <p>{{ t('You are signed in as :current, but the gift is for :email.', { current: signedInAs, email: recipient }) }}</p>
            <button type="button" class="mx-btn mx-btn-primary" @click="signOut">{{ t('Sign out and use the right account') }}</button>
        </template>

        <template v-else-if="state === 'ready'">
            <p>{{ t('Your email is confirmed. Next you set up your access to the media servers.') }}</p>
            <button type="button" class="mx-btn mx-btn-primary" @click="claim">{{ t('Claim the gift') }}</button>
        </template>
    </PublicShell>
</template>

<style scoped>
.gc-form { margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid var(--mx-line); }
.gc-h { margin: 0 0 .25rem; font-size: 1.05rem; }
.gc-errors { margin: 0; padding-left: 1.1rem; }
</style>
