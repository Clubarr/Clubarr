<script setup>
import { newsletterRows } from '../../theme/geometry.js';
import { Link, useForm } from '@inertiajs/vue3';
import AdminSectionNav from '../components/AdminSectionNav.vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, mailLinks: Array, newsletter: Object,
    timezone: String, count: Number, saveUrl: String });
const form = useForm({ subject: '', body: '', include_new: false, send_at: '', ...props.newsletter });
</script>

<template>
    <AppShell :title="newsletter ? 'Edit newsletter' : 'New newsletter'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>{{ newsletter ? 'Edit newsletter' : 'New newsletter' }}</h1>
        <AdminSectionNav :links="mailLinks" :current="current" label="Mail administration" />
        <form class="surface section settings-form" @submit.prevent="form.post(saveUrl)">
            <p class="muted">Goes to {{ count }} subscribed members.</p>
            <label>Subject <input v-model.trim="form.subject" required maxlength="150"></label>
            <label>Text <textarea v-model="form.body" :rows="newsletterRows" required maxlength="10000"></textarea><small class="muted">Plain text. Use an empty line to start a new paragraph.</small></label>
            <label class="checkbox-label"><input v-model="form.include_new" type="checkbox"> Include recently added titles from each member’s own libraries</label>
            <label>Send at ({{ timezone }}) <input v-model="form.send_at" type="datetime-local"><small class="muted">Leave empty to save a draft.</small></label>
            <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul>
            <div class="inline"><button class="button primary" :disabled="form.processing">Save newsletter</button><Link class="button secondary" :href="mailLinks.find(link => link.id === 'newsletters').url">Cancel</Link></div>
        </form>
    </AppShell>
</template>
