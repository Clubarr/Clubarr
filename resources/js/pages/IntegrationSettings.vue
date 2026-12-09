<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import InboundWebhookSettings from '../components/admin/InboundWebhookSettings.vue';
import IntegrationOverview from '../components/admin/IntegrationOverview.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, connections: Array, selected: String, discordUrl: String, integrationOverview: { type: Array, default: () => [] }, webhookSettings: { type: Array, default: null }, webhookHistory: { type: Array, default: () => [] }, selectedTab: { type: String, default: 'connections' } });
const tab = ref(props.selectedTab);
watch(() => props.selectedTab, value => { tab.value = value; });
const refreshing = ref(false);
const testingPlugin = ref(false);
const pluginError = ref('');
const serviceSelect = ref(null);
const selection = ref(props.connections.some(connection => connection.id === props.selected) ? props.selected : props.connections[0].id);
const connection = computed(() => props.connections.find(entry => entry.id === selection.value));
const form = useForm({ url: '', api_key: '', test: false, events_enabled: false });

function loadConnection() {
    form.url = connection.value.url;
    form.api_key = '';
    form.events_enabled = !!connection.value.eventsEnabled;
    form.clearErrors();
}
watch(selection, loadConnection, { immediate: true });

function refresh() {
    router.reload({ only: ['integrationOverview', 'webhookSettings', 'webhookHistory'], onStart: () => { refreshing.value = true; }, onFinish: () => { refreshing.value = false; } });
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
        <div class="cx-integration-page">
        <PageHeader eyebrow="Servers" title="Integration Control Center" description="Connections, health and inbound notifications.">
            <button type="button" class="cx-btn" :disabled="refreshing || form.processing || testingPlugin" @click="refresh">{{ refreshing ? 'Refreshing…' : 'Refresh status' }}</button>
            <Link class="cx-btn" :href="discordUrl">Discord settings</Link>
        </PageHeader>
        <Notice />
        <div v-if="webhookSettings" class="cx-actions cx-integration-tabs" aria-label="Integration sections">
            <button type="button" class="cx-btn" :aria-pressed="tab === 'connections'" @click="tab = 'connections'">Connections</button>
            <button type="button" class="cx-btn" :aria-pressed="tab === 'webhooks'" @click="tab = 'webhooks'">Inbound webhooks</button>
        </div>
        <div v-show="tab === 'connections'" class="cx-integration-section">
        <details class="cx-integration-info"><summary>How health status works</summary><p class="cx-hint">Status is based on observed calls, not a live ping. Healthy observations older than 15 minutes are marked stale. Durations include retries and may be sampled once a minute. Adapter capabilities do not guarantee remote permissions. Connections with the same name and origin share health observations. Circuit timers are a snapshot; refresh to update them.</p></details>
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
                <label v-if="selection === 'tracearr'" class="cx-hint"><span><input v-model="form.events_enabled" type="checkbox" :disabled="form.processing" style="width:auto"> Enable event-assisted monitoring (SSE)</span><small>Reads Tracearr events on the server and refreshes authoritative live data. Polling remains enabled.</small></label>
                <p v-if="!form.url && connection.configured" class="muted">Saving with an empty address removes this connection.</p>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="inline">
                    <button class="button secondary" type="button" :disabled="!form.url || form.processing" @click="save(true)">Test connection</button>
                    <button class="button primary" :disabled="form.processing">Save integration</button>
                </div>
            </form>
        </Panel>
        </div>
        <InboundWebhookSettings v-if="webhookSettings && tab === 'webhooks'" :settings="webhookSettings" :history="webhookHistory" />
        </div>
    </AppShell>
</template>

<style scoped>
.cx-integration-page, .cx-integration-section { display: grid; gap: .85rem; min-width: 0; width: 100%; }
.cx-integration-page > *, .cx-integration-section > * { min-width: 0; }
.cx-integration-page :deep(.cx-page-header > div) { min-width: 0; max-width: 100%; overflow-wrap: anywhere; }
.cx-integration-tabs .cx-btn[aria-pressed=true] { border-color: var(--cx-accent); }
.cx-integration-info { padding: .55rem .75rem; border: 1px solid var(--cx-line); border-radius: var(--cx-radius); }
.cx-integration-info summary { cursor: pointer; font-size: .8rem; color: var(--cx-muted); }
.cx-integration-info p { margin-top: .5rem; }
.cx-integration-page :deep(.settings-form), .cx-integration-page :deep(.settings-form label) { min-width: 0; }
.cx-integration-page :deep(.settings-form input), .cx-integration-page :deep(.settings-form select) { min-width: 0; width: 100%; max-width: 100%; }
</style>
