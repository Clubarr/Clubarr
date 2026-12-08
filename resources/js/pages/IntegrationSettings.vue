<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import IntegrationOverview from '../components/admin/IntegrationOverview.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, connections: Array, selected: String, discordUrl: String, integrationOverview: { type: Array, default: () => [] } });
const refreshing = ref(false);
const testingPlugin = ref(false);
const pluginError = ref('');
const serviceSelect = ref(null);
const selection = ref(props.connections.some(connection => connection.id === props.selected) ? props.selected : props.connections[0].id);
const connection = computed(() => props.connections.find(entry => entry.id === selection.value));
const form = useForm({ url: '', api_key: '', test: false });

function loadConnection() {
    form.url = connection.value.url;
    form.api_key = '';
    form.clearErrors();
}
watch(selection, loadConnection, { immediate: true });

function refresh() {
    router.reload({ only: ['integrationOverview'], onStart: () => { refreshing.value = true; }, onFinish: () => { refreshing.value = false; } });
}
async function selectConnection(provider) {
    if (form.processing) return;
    selection.value = provider;
    await nextTick();
    serviceSelect.value?.focus();
}

function testPlugin(url) {
    if (testingPlugin.value || form.processing || refreshing.value) return;
    pluginError.value = '';
    router.post(url, {}, {
        preserveScroll: true,
        onStart: () => { testingPlugin.value = true; },
        onError: errors => { pluginError.value = errors.plugin_probe ?? 'Connection test failed.'; },
        onFinish: () => { testingPlugin.value = false; },
    });
}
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
        <PageHeader eyebrow="Servers" title="Integration Control Center" description="Configured connections, recent observations and adapter capabilities.">
            <button type="button" class="cx-btn" :disabled="refreshing || form.processing || testingPlugin" @click="refresh">{{ refreshing ? 'Refreshing…' : 'Refresh status' }}</button>
            <Link class="cx-btn" :href="discordUrl">Discord settings</Link>
        </PageHeader>
        <Notice />
        <p class="cx-hint">Status is based on observed calls, not a live ping. Healthy observations older than 15 minutes are marked stale. Durations include retries and may be sampled once a minute. Adapter capabilities do not guarantee remote permissions. Connections with the same name and origin share health observations. Circuit timers are a snapshot; refresh to update them.</p>
        <p v-if="pluginError" class="cx-notice is-fail" role="alert">{{ pluginError }}</p>
        <IntegrationOverview :rows="integrationOverview" :busy="form.processing || testingPlugin || refreshing" @select="selectConnection" @test="testPlugin" />
        <Panel title="Service connection" description="Configure and test a global API connection.">
            <form class="settings-form" @submit.prevent="save(false)">
                <label>Service
                    <select ref="serviceSelect" v-model="selection" :disabled="form.processing">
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
        </Panel>
    </AppShell>
</template>
