<script setup>
import { useForm } from '@inertiajs/vue3';
import { KeyRound, UserPlus } from 'lucide-vue-next';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ admin: Boolean, challenge: Boolean, storeUrl: String, verifyUrl: String, cancelUrl: String, resetUrl: String, applyUrl: String, returnAccessUrl: String, sso: Object, error: String, notice: String });
const credentials = useForm({ email: '', password: '', remember: false });
const verification = useForm({ code: '', recovery: false });
const cancel = useForm({});

function signIn() {
    credentials.post(props.storeUrl, { onFinish: () => credentials.reset('password') });
}

function verify() {
    verification.post(props.verifyUrl, { onFinish: () => verification.reset('code') });
}

function toggleRecovery() {
    verification.recovery = !verification.recovery;
    verification.reset('code');
    verification.clearErrors();
}
</script>

<template>
    <PublicShell :title="challenge ? 'Two-factor sign-in' : admin ? 'Admin sign-in' : 'Sign in'">
        <p v-if="error" class="errors" role="alert">{{ error }}</p>
        <p v-if="notice" role="status">{{ notice }}</p>
        <template v-if="challenge">
            <p class="muted">{{ verification.recovery ? 'Enter one of your saved recovery codes.' : 'Enter the six-digit code from your authenticator app.' }}</p>
            <form class="public-form" @submit.prevent="verify">
                <label>{{ verification.recovery ? 'Recovery code' : 'Authenticator code' }}
                    <input v-model.trim="verification.code" :inputmode="verification.recovery ? 'text' : 'numeric'"
                        :maxlength="verification.recovery ? 64 : 6" :pattern="verification.recovery ? undefined : '[0-9]{6}'" autocomplete="one-time-code" required>
                </label>
                <p v-if="verification.errors.code" class="errors" role="alert">{{ verification.errors.code }}</p>
                <button class="button primary" :disabled="verification.processing">Verify and sign in</button>
                <div class="dialog-actions">
                    <button class="button secondary" type="button" @click="toggleRecovery">{{ verification.recovery ? 'Use authenticator' : 'Use a recovery code' }}</button>
                    <button class="button secondary" type="button" :disabled="cancel.processing" @click="cancel.post(cancelUrl)">Start over</button>
                </div>
            </form>
        </template>
        <template v-else>
            <a v-if="sso" class="button secondary" :href="sso.url"><KeyRound :size="18" /> {{ sso.label }}</a>
            <form class="public-form" @submit.prevent="signIn">
                <label>Email<input v-model.trim="credentials.email" type="email" autocomplete="username" maxlength="190" required></label>
                <label>Password<input v-model="credentials.password" type="password" autocomplete="current-password" maxlength="1024" required></label>
                <label class="remember-login"><input v-model="credentials.remember" type="checkbox"> Remember me</label>
                <ul v-if="credentials.hasErrors" class="errors" role="alert"><li v-for="(error, field) in credentials.errors" :key="field">{{ error }}</li></ul>
                <button class="button primary" :disabled="credentials.processing">Sign in</button>
                <a class="text-link" :href="resetUrl">Forgot your Clubarr password?</a>
            </form>
            <div v-if="applyUrl" class="sign-in-apply">
                <p>New to the club?</p>
                <a class="button secondary" :href="applyUrl"><UserPlus :size="16" aria-hidden="true" /> Apply to join</a>
            </div>
            <p v-if="returnAccessUrl" class="media-password"><a class="text-link" :href="returnAccessUrl">Request access again</a></p>
            <details v-if="!admin" class="media-password">
                <summary>Forgot your media server password?</summary>
                <p class="muted">Sign in to Clubarr, open My access, then choose New password on the media server.</p>
            </details>
        </template>
    </PublicShell>
</template>

<style scoped>
.sign-in-apply { border-top: 1px solid var(--line); margin-top: 1.25rem; padding-top: 1rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; }
.media-password { margin-top: .9rem; }
.media-password summary { cursor: pointer; color: var(--quiet); font-size: .85rem; }
.media-password p { margin-top: .45rem; }
.public-form .remember-login { display: flex; align-items: center; gap: .45rem; }
</style>
