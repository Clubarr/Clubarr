<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ storeUrl: String });
const form = useForm({ token: '', site_name: 'Clubarr Next', name: '', email: '', password: '', password_confirmation: '', require_2fa: true });

function submit() {
    form.post(props.storeUrl, { onError: () => form.reset('token', 'password', 'password_confirmation') });
}
</script>

<template>
    <PublicShell title="Set up Clubarr">
        <p class="muted">Use the setup token from your Clubarr container log to create the first admin account.</p>
        <form class="public-form" @submit.prevent="submit">
            <label>Setup token<input v-model.trim="form.token" type="password" maxlength="128" autocomplete="off" required></label>
            <label>Site name<input v-model.trim="form.site_name" maxlength="60" required></label>
            <label>Your name<input v-model.trim="form.name" maxlength="100" autocomplete="name" required></label>
            <label>Your email<input v-model.trim="form.email" type="email" maxlength="190" autocomplete="email" required></label>
            <label>Password<input v-model="form.password" type="password" minlength="12" autocomplete="new-password" required></label>
            <label>Confirm password<input v-model="form.password_confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
            <fieldset>
                <legend>Admin sign-in</legend>
                <label><input v-model="form.require_2fa" type="checkbox"> Require two-factor sign-in for admins</label>
            </fieldset>
            <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            <button class="button primary" :disabled="form.processing">Create admin account</button>
        </form>
    </PublicShell>
</template>
