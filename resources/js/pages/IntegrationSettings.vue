<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, connections: Array, selected: String, discordUrl: String });
const page = usePage();
const selection = ref(props.connections.some(connection => connection.id === props.selected) ? props.selected : props.connections[0].id);
const connection = computed(() => props.connections.find(entry => entry.id === selection.value));
const form = useForm({ url: '', api_key: '', test: false });

function loadConnection() {
    form.url = connection.value.url;
    form.api_key = '';
    form.clearErrors();
}
watch(selection, loadConnection, { immediate: true });

function save(test) {
    form.test = test;
    form.post(connection.value.saveUrl, {
        preserveScroll: true,
        onSuccess: () => { if (!test) loadConnection(); },
    });
}
</script>

<template>
    <AppShell title="Integrations" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Integrations</h1>
            <Link class="button secondary" :href="discordUrl">Discord settings</Link>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <h2>Service connection</h2>
            <form class="settings-form" @submit.prevent="save(false)">
                <label>Service
                    <select v-model="selection" :disabled="form.processing">
                        <option v-for="entry in connections" :key="entry.id" :value="entry.id">{{ entry.name }}{{ entry.configured ? ' · Configured' : '' }}</option>
                    </select>
                </label>
                <p v-if="['sonarr', 'radarr'].includes(selection)" class="muted">
                    This connection provides Coming soon.
                    <Link class="text-link" :href="urls.requestSettings">Set up direct requests for a media server</Link>
                </p>
                <label>Internal address<input v-model.trim="form.url" type="url" :disabled="form.processing"></label>
                <label>API key<input v-model="form.api_key" type="password" maxlength="500" autocomplete="off" :disabled="form.processing"
                    :placeholder="connection.configured ? 'Leave empty to keep the current key' : undefined"></label>
                <p v-if="!form.url && connection.configured" class="muted">Saving with an empty address removes this connection.</p>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="inline">
                    <button class="button secondary" type="button" :disabled="!form.url || form.processing" @click="save(true)">Test connection</button>
                    <button class="button primary" :disabled="form.processing">Save integration</button>
                </div>
            </form>
        </section>
    </AppShell>
</template>
