<script setup>
import { fieldRows } from '../../theme/geometry.js';
import { useForm, usePage } from '@inertiajs/vue3';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ subject: String, closed: Boolean, messages: Array, replyUrl: String });
const page = usePage();
const form = useForm({ body: '' });

function reply() {
    form.post(props.replyUrl, { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <PublicShell :title="subject" wide>
        <ol class="lines guest-thread">
            <li v-for="message in messages" :key="message.id">
                <div>
                    <strong>{{ message.author }}</strong>
                    <small class="muted">{{ message.date }}</small>
                    <p>{{ message.body }}</p>
                </div>
            </li>
        </ol>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <p v-if="closed" class="muted">This conversation is closed.</p>
        <form v-else class="public-form" @submit.prevent="reply">
            <label>Your answer<textarea v-model.trim="form.body" :rows="fieldRows" maxlength="4000" required></textarea></label>
            <p v-if="form.errors.body" class="errors" role="alert">{{ form.errors.body }}</p>
            <button class="button primary" :disabled="form.processing">Send reply</button>
        </form>
    </PublicShell>
</template>

<style scoped src="../../theme/pages/GuestConversation.css"></style>
