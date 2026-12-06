<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { t } from '../../support/i18n.js';
import MxNotice from './MxNotice.vue';
import MxStatus from './MxStatus.vue';

// Two-factor sign-in with an authenticator app: set up, new recovery codes, turn off.
const props = defineProps({ enabled: Boolean, security: { type: Object, required: true } });
const page = usePage();
const setup = ref(null);
const mode = ref(props.enabled ? 'recover' : 'start');
const form = useForm({ password: '', code: '' });
const qr = computed(() => (setup.value && typeof window !== 'undefined' && window.clubarrQr ? window.clubarrQr(setup.value.uri) : ''));
const codes = computed(() => page.flash?.recoveryCodes);

function submit(next = mode.value) {
    form.post(props.security[next], {
        preserveScroll: true,
        onSuccess: response => {
            setup.value = next === 'start' ? response.flash.twoFactorSetup : null;
            mode.value = props.enabled ? 'recover' : 'start';
            form.reset();
        },
    });
}
</script>

<template>
    <section class="mx-card tf" id="security" aria-labelledby="tf-title">
        <div class="mx-section-head">
            <h3 id="tf-title">{{ t('Two-factor sign-in') }}</h3>
            <MxStatus :status="enabled ? 'active' : 'inactive'" :label="enabled ? t('On') : t('Off')" />
        </div>
        <MxNotice v-if="security.adminSetup && !enabled" tone="warn" :title="t('Set up an authenticator before opening the admin area.')" />
        <p class="mx-muted">{{ enabled ? t('Signing in asks for a code from your authenticator app.') : t('Add an authenticator app, so a password alone is not enough to sign in.') }}</p>

        <MxNotice v-if="codes?.length" tone="ok" :title="t('Save these recovery codes')">
            <p>{{ t('Each code works once. Keep them somewhere private.') }}</p>
            <ul class="tf-codes"><li v-for="code in codes" :key="code"><code>{{ code }}</code></li></ul>
            <template v-if="security.required" #actions><a class="mx-btn mx-btn-small" href="/admin">{{ t('Open the admin area') }}</a></template>
        </MxNotice>

        <form v-if="setup" class="mx-form" @submit.prevent="submit('enable')">
            <p>{{ t('Scan the QR code with your authenticator app, or type the setup key.') }}</p>
            <div class="tf-qr" role="img" :aria-label="t('QR code for your authenticator app')" v-html="qr"></div>
            <label class="mx-field"><span>{{ t('Setup key') }}</span><input class="mx-input" :value="setup.secret" readonly></label>
            <label class="mx-field"><span>{{ t('Code from the app') }}</span>
                <input v-model.trim="form.code" class="mx-input" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required :aria-invalid="form.errors.code ? 'true' : undefined">
            </label>
            <p v-if="form.errors.code" class="mx-error" role="alert">{{ form.errors.code }}</p>
            <div><button class="mx-btn mx-btn-primary" :disabled="form.processing">{{ t('Turn on two-factor sign-in') }}</button></div>
        </form>

        <form v-else class="mx-form" @submit.prevent="submit()">
            <label v-if="enabled" class="mx-field"><span>{{ t('What do you want to do?') }}</span>
                <select v-model="mode" @change="form.resetAndClearErrors()">
                    <option value="recover">{{ t('Make new recovery codes') }}</option>
                    <option v-if="!security.required" value="disable">{{ t('Turn off two-factor sign-in') }}</option>
                </select>
            </label>
            <label class="mx-field"><span>{{ t('Current password') }}</span>
                <input v-model="form.password" class="mx-input" type="password" autocomplete="current-password" required :aria-invalid="form.errors.password ? 'true' : undefined">
            </label>
            <label v-if="mode === 'disable'" class="mx-field"><span>{{ t('Code from the app') }}</span>
                <input v-model.trim="form.code" class="mx-input" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
            </label>
            <ul v-if="form.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            <div>
                <button class="mx-btn" :class="mode === 'disable' ? 'mx-btn-danger' : enabled ? '' : 'mx-btn-primary'" :disabled="form.processing">
                    {{ !enabled ? t('Set up an authenticator') : mode === 'disable' ? t('Turn off two-factor sign-in') : t('Make new recovery codes') }}
                </button>
            </div>
        </form>
    </section>
</template>

<style scoped>
.tf { display: grid; gap: .9rem; }
.tf-qr { width: min(100%, 12rem); padding: .5rem; border-radius: var(--mx-radius-sm); background: #fff; }
.tf-qr :deep(svg) { display: block; width: 100%; }
.tf-codes { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .35rem; margin: .5rem 0 0; padding: 0; list-style: none; }
</style>
