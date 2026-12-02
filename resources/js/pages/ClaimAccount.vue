<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ claim: Object, signedIn: Boolean });
const form = useForm({ name: props.claim?.username ?? '', email: '', password: '', password_confirmation: '' });

function submit() {
    form.post(props.claim.storeUrl, { onError: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <PublicShell :title="claim ? 'Link your media account' : 'This link can’t be used'">
        <p v-if="!claim" class="muted">It has already been used, has expired, or is invalid. Ask the person who sent it for a new link.</p>
        <template v-else>
            <p>Link <strong>{{ claim.username }}</strong> on <strong>{{ claim.server }}</strong> to your Clubarr account.</p>
            <form class="public-form" @submit.prevent="submit">
                <template v-if="!signedIn">
                    <label>Your name<input v-model.trim="form.name" maxlength="100" autocomplete="name" required></label>
                    <label>Email<input v-model.trim="form.email" type="email" maxlength="190" autocomplete="email" required></label>
                    <label>Clubarr password<input v-model="form.password" type="password" minlength="10" autocomplete="new-password" required></label>
                    <label>Confirm password<input v-model="form.password_confirmation" type="password" minlength="10" autocomplete="new-password" required></label>
                    <p class="muted">Your existing media server password stays the same.</p>
                </template>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <button class="button primary" :disabled="form.processing">{{ signedIn ? 'Add to my account' : 'Create my account' }}</button>
            </form>
            <p v-if="!signedIn" class="muted">Already a member? <a class="text-link" href="/login">Sign in</a>, then reopen this link.</p>
        </template>
    </PublicShell>
</template>
