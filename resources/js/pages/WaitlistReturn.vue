<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';

defineProps({ storeUrl: String, server: String });
const form = useForm({});
</script>

<template>
    <PublicShell title="Restore media access">
        <p>Accept your reserved place on {{ server }} using your existing Clubarr account.</p>
        <form class="public-form" @submit.prevent="form.post(storeUrl)">
            <p v-if="form.errors.restore" class="errors" role="alert">{{ form.errors.restore }}</p>
            <button type="submit" class="button primary" :disabled="form.processing">Restore access</button>
        </form>
    </PublicShell>
</template>
