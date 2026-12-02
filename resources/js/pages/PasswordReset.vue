<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ storeUrl: String, loginUrl: String, resetting: Boolean });
const page = usePage();
const form = useForm(props.resetting ? { password: '', password_confirmation: '' } : { email: '' });

function submit() {
    form.post(props.storeUrl, { onError: () => { if (props.resetting) form.reset(); } });
}
</script>

<template>
    <PublicShell :title="resetting ? 'Choose a new password' : 'Reset your password'">
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <form v-else class="public-form" @submit.prevent="submit">
            <template v-if="resetting">
                <label>New password<input v-model="form.password" type="password" minlength="10" autocomplete="new-password" required></label>
                <label>Confirm password<input v-model="form.password_confirmation" type="password" minlength="10" autocomplete="new-password" required></label>
            </template>
            <label v-else>Email<input v-model.trim="form.email" type="email" maxlength="190" autocomplete="email" required></label>
            <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            <button class="button primary" :disabled="form.processing">{{ resetting ? 'Save new password' : 'Send reset link' }}</button>
        </form>
        <p><Link class="text-link" :href="loginUrl">Back to sign-in</Link></p>
    </PublicShell>
</template>
