<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({ enabled: Boolean, security: Object });
const page = usePage();
const setup = ref(null);
const mode = ref('start');
const form = useForm({ password: '', code: '' });
const qr = computed(() => setup.value ? window.clubarrQr(setup.value.uri) : '');
const codes = computed(() => page.flash.recoveryCodes);

function submit() {
    form.post(props.security[mode.value], {
        preserveScroll: true,
        onSuccess: response => {
            setup.value = mode.value === 'start' ? response.flash.twoFactorSetup : null;
            mode.value = 'start';
            form.reset();
        },
    });
}
</script>

<template>
    <section class="surface section" id="security">
        <h2>Two-factor sign-in</h2>
        <p v-if="security.adminSetup && !enabled" role="status">Set up an authenticator before opening the admin panel.</p>
        <p v-else class="muted">{{ enabled ? 'Your account uses an authenticator app.' : 'Add an authenticator app to protect your Clubarr account.' }}</p>
        <div v-if="codes?.length" class="recovery" role="status">
            <h3>Save these recovery codes</h3>
            <p>Each code works once. Keep them somewhere private.</p>
            <ul><li v-for="code in codes" :key="code"><code>{{ code }}</code></li></ul>
            <a v-if="security.required" class="button secondary" href="/admin">Open admin panel</a>
        </div>
        <form v-if="setup" class="public-form" @submit.prevent="mode = 'enable'; submit()">
            <p>Scan the QR code in your authenticator app, or enter the setup key manually.</p>
            <div class="auth-qr" role="img" aria-label="Authenticator setup QR code" v-html="qr"></div>
            <label>Setup key<input :value="setup.secret" readonly></label>
            <label>Authenticator code<input v-model.trim="form.code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label>
            <p v-if="form.errors.code" class="errors" role="alert">{{ form.errors.code }}</p>
            <button class="button primary" :disabled="form.processing">Enable two-factor sign-in</button>
        </form>
        <form v-else class="public-form" @submit.prevent="submit">
            <label v-if="enabled">Manage two-factor sign-in
                <select v-model="mode" @change="form.resetAndClearErrors()">
                    <option value="recover">Generate new recovery codes</option>
                    <option v-if="!security.required" value="disable">Disable two-factor sign-in</option>
                    <option value="start" disabled>Choose an action</option>
                </select>
            </label>
            <template v-if="!enabled || mode !== 'start'">
                <label>Current password<input v-model="form.password" type="password" autocomplete="current-password" required></label>
                <label v-if="mode === 'disable'">Authenticator code<input v-model.trim="form.code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <button class="button secondary" :disabled="form.processing">{{ enabled ? 'Confirm' : 'Set up authenticator' }}</button>
            </template>
        </form>
    </section>
</template>

<style scoped>
.auth-qr { width: min(100%, 12rem); background: white; padding: .5rem; border-radius: .5rem; }
.auth-qr :deep(svg) { display: block; width: 100%; }
.recovery { margin-block: 1rem; }
.recovery ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: .4rem; }
</style>
