<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowUpRight } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, server: Object, types: Object,
    saveUrl: String, plexSetupUrl: String, requestSetupUrl: String,
});
const form = useForm({
    type: props.server?.type ?? 'jellyfin', name: props.server?.name ?? '', url: props.server?.url ?? '',
    public_url: props.server?.public_url ?? '', api_key: '', capacity: props.server?.capacity ?? null,
    is_enabled: props.server?.is_enabled ?? true,
});

function save() {
    form.post(props.saveUrl, { onSuccess: () => { form.api_key = ''; } });
}
</script>

<template>
    <AppShell :title="server ? 'Server connection' : 'Add server'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div>
                <Link class="text-link" :href="urls.servers"><ArrowLeft :size="16" /> Media servers</Link>
                <h1>{{ server ? server.name : 'Add server' }}</h1>
            </div>
            <Link v-if="requestSetupUrl" class="button secondary" :href="requestSetupUrl">Request settings <ArrowUpRight :size="16" /></Link>
        </header>
        <section class="surface section">
            <h2>Connection</h2>
            <form class="settings-form" @submit.prevent="save">
                <div class="form-grid">
                    <label>Server type
                        <select v-model="form.type" :disabled="!!server">
                            <option v-for="(label, value) in types" :key="value" :value="value">{{ label }}</option>
                        </select>
                    </label>
                    <label>Display name<input v-model.trim="form.name" maxlength="60" required></label>
                </div>
                <p v-if="form.type === 'plex'"><a class="text-link" :href="plexSetupUrl">Sign in with Plex or find a Plex server <ArrowUpRight :size="16" /></a></p>
                <label>Internal address<input v-model.trim="form.url" type="url" required placeholder="http://192.168.1.10:8096"></label>
                <label v-if="form.type !== 'plex'">Address members open<input v-model.trim="form.public_url" type="url" placeholder="Uses the internal address if empty"></label>
                <label>{{ form.type === 'plex' ? 'Plex owner token' : 'API key' }}
                    <input v-model="form.api_key" type="password" maxlength="500" autocomplete="off" :required="!server"
                        :placeholder="server ? 'Leave empty to keep the current key' : undefined">
                </label>
                <label>Maximum members<input v-model.number="form.capacity" type="number" min="1" max="100000" placeholder="Unlimited"></label>
                <label class="checkbox-label"><input v-model="form.is_enabled" type="checkbox"> Enable invitations to this server</label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <button class="button primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : (server ? 'Save server' : 'Connect and add server') }}</button>
            </form>
        </section>
    </AppShell>
</template>
