<script setup>
import { useForm } from '@inertiajs/vue3';
import { KeyRound, UserPlus } from 'lucide-vue-next';
import { onUnmounted, ref } from 'vue';
import MxNotice from '../components/member/MxNotice.vue';
import PublicShell from '../components/PublicShell.vue';
import { t } from '../support/i18n.js';
import { signInAttempt } from '../support/signInAttempt.js';

const props = defineProps({ admin: Boolean, challenge: Boolean, storeUrl: String, verifyUrl: String, cancelUrl: String, resetUrl: String, applyUrl: String, returnAccessUrl: String, sso: Object, error: String, notice: String });
const credentials = useForm({ email: '', password: '', remember: false });
const verification = useForm({ code: '', recovery: false });
const cancel = useForm({});

const failure = ref('');
const loginAttempt = signInAttempt(credentials, 'password', value => { failure.value = value; });
const verificationAttempt = signInAttempt(verification, 'code', value => { failure.value = value; });

function signIn() { loginAttempt.start(props.storeUrl); }
function verify() { verificationAttempt.start(props.verifyUrl); }

onUnmounted(() => {
    loginAttempt.dispose();
    verificationAttempt.dispose();
});

function toggleRecovery() {
    verification.recovery = !verification.recovery;
    verification.reset('code');
    verification.clearErrors();
}
</script>

<template>
    <PublicShell :title="challenge ? t('Two-factor sign-in') : admin ? t('Admin sign-in') : t('Sign in')" :showcase="!admin && !challenge">
        <MxNotice v-if="error" tone="fail">{{ error }}</MxNotice>
        <MxNotice v-if="failure" tone="fail">{{ failure === 'timeout' ? t('Sign-in took too long. Please try again.') : t('Could not connect. Check your connection and try again.') }}</MxNotice>
        <div aria-live="polite"><MxNotice v-if="notice" tone="info">{{ notice }}</MxNotice></div>
        <template v-if="challenge">
            <p class="mx-muted">{{ verification.recovery ? t('Enter one of your saved recovery codes.') : t('Enter the six-digit code from your authenticator app.') }}</p>
            <form class="mx-form" @submit.prevent="verify">
                <div class="mx-field">
                    <label for="signin-code">{{ verification.recovery ? t('Recovery code') : t('Authenticator code') }}</label>
                    <input id="signin-code" v-model.trim="verification.code" class="mx-input" :inputmode="verification.recovery ? 'text' : 'numeric'"
                        :maxlength="verification.recovery ? 64 : 6" :pattern="verification.recovery ? undefined : '[0-9]{6}'" autocomplete="one-time-code" required
                        :aria-invalid="verification.errors.code ? 'true' : undefined" :aria-describedby="verification.errors.code ? 'signin-code-error' : undefined">
                    <p v-if="verification.errors.code" id="signin-code-error" class="mx-error" role="alert">{{ verification.errors.code }}</p>
                </div>
                <button class="mx-btn mx-btn-primary" :disabled="verification.processing">{{ verification.processing ? t('Signing in…') : t('Verify and sign in') }}</button>
                <div class="mx-actions">
                    <button class="mx-btn" type="button" :disabled="verification.processing" @click="toggleRecovery">{{ verification.recovery ? t('Use authenticator') : t('Use a recovery code') }}</button>
                    <button class="mx-btn mx-btn-quiet" type="button" :disabled="cancel.processing" @click="cancel.post(cancelUrl)">{{ t('Start over') }}</button>
                </div>
            </form>
        </template>
        <template v-else>
            <a v-if="sso" class="mx-btn" :href="sso.url"><KeyRound :size="18" aria-hidden="true" /> {{ sso.label }}</a>
            <form class="mx-form" @submit.prevent="signIn">
                <div class="mx-field">
                    <label for="signin-email">{{ t('Email') }}</label>
                    <input id="signin-email" v-model.trim="credentials.email" class="mx-input" type="email" autocomplete="username" maxlength="190" required
                        :aria-invalid="credentials.errors.email ? 'true' : undefined" :aria-describedby="credentials.errors.email ? 'signin-credentials-errors' : undefined">
                </div>
                <div class="mx-field">
                    <label for="signin-password">{{ t('Password') }}</label>
                    <input id="signin-password" v-model="credentials.password" class="mx-input" type="password" autocomplete="current-password" maxlength="1024" required
                        :aria-invalid="credentials.errors.password ? 'true' : undefined" :aria-describedby="credentials.errors.password ? 'signin-credentials-errors' : undefined">
                </div>
                <label class="mx-check"><input v-model="credentials.remember" type="checkbox"> <span>{{ t('Remember me') }}</span></label>
                <ul v-if="credentials.hasErrors" id="signin-credentials-errors" class="mx-error sign-in-errors" role="alert"><li v-for="(error, field) in credentials.errors" :key="field">{{ error }}</li></ul>
                <button class="mx-btn mx-btn-primary" :disabled="credentials.processing">{{ credentials.processing ? t('Signing in…') : t('Sign in') }}</button>
                <a class="mx-link" :href="resetUrl">{{ t('Forgot your Clubarr password?') }}</a>
            </form>
            <div v-if="applyUrl" class="sign-in-apply">
                <p>{{ t('New to the club?') }}</p>
                <a class="mx-btn" :href="applyUrl"><UserPlus :size="16" aria-hidden="true" /> {{ t('Apply to join') }}</a>
            </div>
            <p v-if="returnAccessUrl"><a class="mx-link" :href="returnAccessUrl">{{ t('Request access again') }}</a></p>
            <details v-if="!admin" class="media-password">
                <summary>{{ t('Forgot your media server password?') }}</summary>
                <p class="mx-muted">{{ t('Sign in to Clubarr, open My access, then choose New password on the media server.') }}</p>
            </details>
        </template>
    </PublicShell>
</template>

<style scoped>
.sign-in-apply { min-width: 0; border-top: 1px solid var(--mx-line); padding-top: 1rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; }
.mx-form > .mx-btn-primary { min-height: 3rem; }
.sign-in-errors { margin: 0; padding-left: 1.1rem; }
.media-password summary { min-height: 1.75rem; cursor: pointer; color: var(--mx-muted); font-size: .875rem; }
.media-password p { margin-top: .45rem; }
</style>
