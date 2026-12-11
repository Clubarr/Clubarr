<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import InboundWebhookSettings from '../components/admin/InboundWebhookSettings.vue';
import IntegrationOverview from '../components/admin/IntegrationOverview.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, connections: Array, selected: String, discordUrl: String, checkUrl: String, addMediaUrl: String, integrationOverview: { type: Array, default: () => [] }, webhookSettings: { type: Array, default: null }, webhookHistory: { type: Array, default: () => [] }, selectedTab: { type: String, default: 'connections' } });
const tab = ref(props.selectedTab);
watch(() => props.selectedTab, value => { tab.value = value; });
const refreshing = ref(false);
const testingPlugin = ref(false);
const pluginError = ref('');
const editorOpen = ref(!!props.selected);
const adding = ref(false);
const pendingRemove = ref(null);
const actionBusy = ref(false);
const actionError = ref('');
let poll = null;
const editorDialog = ref(null);
const selection = ref(props.connections.some(connection => connection.id === props.selected) ? props.selected : props.connections[0].id);
const connection = computed(() => props.connections.find(entry => entry.id === selection.value));
const unused = computed(() => props.connections.filter(entry => !entry.configured));
const busy = computed(() => refreshing.value || form.processing || testingPlugin.value || actionBusy.value);
const form = useForm({ url: '', api_key: '', test: false, events_enabled: false });

function loadConnection() {
    if (!connection.value) return;
    form.url = connection.value.url;
    form.api_key = '';
    form.events_enabled = !!connection.value.eventsEnabled;
    form.clearErrors();
}
watch(selection, loadConnection, { immediate: true });

function refresh(automatic = false) {
    if (busy.value || (automatic && (document.hidden || tab.value !== 'connections' || editorOpen.value || pendingRemove.value))) return;
    router.reload({ only: automatic ? ['integrationOverview'] : ['integrationOverview', 'webhookSettings', 'webhookHistory'], onStart: () => { refreshing.value = true; }, onFinish: () => { refreshing.value = false; } });
}
function syncEditorDialog() {
    if (editorOpen.value && !editorDialog.value?.open) {
        editorDialog.value?.showModal();
    } else if (!editorOpen.value && editorDialog.value?.open) {
        editorDialog.value.close();
    }
}
watch(editorOpen, syncEditorDialog, { flush: 'post' });
onMounted(() => {
    syncEditorDialog();
    poll = setInterval(() => refresh(true), 30000);
});
onBeforeUnmount(() => clearInterval(poll));
function closeEditor() {
    if (form.processing) return;
    form.api_key = '';
    form.clearErrors();
    editorOpen.value = false;
}
function selectConnection(provider) {
    if (busy.value) return;
    adding.value = false;
    selection.value = provider;
    loadConnection();
    editorOpen.value = true;
}
function addConnection() {
    if (busy.value) return;
    adding.value = true;
    editorOpen.value = true;
    if (unused.value.length) {
        selection.value = unused.value[0].id;
        loadConnection();
    }
    loadConnection();
}
function probe(target) {
    if (busy.value) return;
    actionError.value = '';
    router.post(props.checkUrl, { target }, {
        preserveScroll: true,
        onStart: () => { actionBusy.value = true; },
        onError: errors => { actionError.value = errors.probe ?? 'Connection check failed.'; },
        onFinish: () => { actionBusy.value = false; },
    });
}
function requestRemove(row) {
    if (busy.value) return;
    actionError.value = '';
    pendingRemove.value = row;
}
function removeConnection() {
    const row = pendingRemove.value;
    if (!row || busy.value) return;
    const saved = props.connections.find(entry => entry.id === row.select_provider);
    const url = row.remove_url ?? saved?.saveUrl;
    if (!url) return;
    const data = row.remove_url ? { type: row.remove_type, enabled: false, return_to_integrations: true } : { url: '', api_key: '', test: false };
    router.post(url, data, {
        preserveScroll: true,
        onStart: () => { actionBusy.value = true; },
        onSuccess: () => { pendingRemove.value = null; editorOpen.value = false; },
        onError: errors => { actionError.value = errors.connection ?? errors.url ?? 'Could not remove the connection.'; },
        onFinish: () => { actionBusy.value = false; },
    });
}

function testPlugin(url) {
    if (busy.value) return;
    pluginError.value = '';
    router.post(url, {}, {
        preserveScroll: true,
        onStart: () => { testingPlugin.value = true; },
        onError: errors => { pluginError.value = errors.plugin_probe ?? 'Connection test failed.'; },
        onFinish: () => { testingPlugin.value = false; },
    });
}
function save(test) {
    if (busy.value || !connection.value || !form.url) return;
    form.test = test;
    form.post(connection.value.saveUrl, {
        preserveScroll: true,
        onSuccess: () => { if (!test) { loadConnection(); editorOpen.value = false; } },
    });
}
</script>

<template>
    <AppShell title="Integrations" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-integration-page">
        <PageHeader eyebrow="Servers" title="Integration Control Center" description="Connections, health and inbound notifications.">
            <button type="button" class="cx-btn is-primary" :disabled="busy" @click="tab = 'connections'; addConnection()">+ Add integration</button>
            <button type="button" class="cx-btn" :disabled="busy" @click="probe('all')">Test all services</button>
            <button type="button" class="cx-btn" :disabled="busy" @click="refresh()">{{ refreshing ? 'Refreshing…' : 'Refresh status' }}</button>
        </PageHeader>
        <Notice />
        <div v-if="webhookSettings" class="cx-actions cx-integration-tabs" role="group" aria-label="Integration sections">
            <button type="button" class="cx-btn" :aria-pressed="tab === 'connections'" @click="tab = 'connections'">Connections</button>
            <button type="button" class="cx-btn" :aria-pressed="tab === 'webhooks'" @click="tab = 'webhooks'">Inbound webhooks</button>
        </div>
        <div v-show="tab === 'connections'" class="cx-integration-section">
        <details class="cx-integration-info"><summary>How health status works</summary><p class="cx-hint">Configured service connections are checked every five minutes; media servers use their existing health checks. Healthy observations older than 15 minutes are stale. A service probe validates saved credentials; until the first probe, status is based on observed API calls. Shared cards require identical provider, address and credentials. Adapter capabilities do not guarantee every remote permission. Visible status refreshes every 30 seconds when you are not editing.</p></details>
        <p v-if="pluginError" class="cx-notice is-fail" role="alert">{{ pluginError }}</p>
        <p v-if="actionError && !pendingRemove" class="cx-notice is-fail" role="alert">{{ actionError }}</p>
        <dialog ref="editorDialog" class="cx-dialog cx-settings-dialog cx-integration-editor" aria-labelledby="integration-editor-title" @cancel.prevent="closeEditor">
            <div class="cx-dialog-head">
                <h2 id="integration-editor-title">{{ adding ? 'Add integration' : 'Edit integration · ' + (connection?.name ?? '') }}</h2>
                <button type="button" class="cx-btn" :disabled="form.processing" @click="closeEditor">Close</button>
            </div>
            <div class="cx-dialog-body">
            <p class="cx-hint">Connect a service or manage its settings.</p>
            <div v-if="adding" class="cx-actions">
                <Link v-if="addMediaUrl" class="cx-btn" :href="addMediaUrl">Add media server</Link>
                <Link class="cx-btn" :href="urls.requestSettings">Add direct request connection</Link>
                <Link class="cx-btn" :href="discordUrl">Discord settings</Link>
            </div>
            <p v-if="adding && !unused.length" class="cx-hint">All global API providers are configured.</p>
            <form v-if="connection && (!adding || unused.length)" class="settings-form" @submit.prevent="save(false)">
                <label>Service
                    <select v-model="selection" :disabled="busy || !adding">
                        <option v-for="entry in (adding ? unused : connections)" :key="entry.id" :value="entry.id">{{ entry.name }}{{ entry.configured ? ' · Configured' : '' }}</option>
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
                <p v-if="connection.configured" class="muted">Use Remove on the connection card to disconnect this service.</p>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="cx-actions cx-editor-actions">
                    <button class="cx-btn" type="button" :disabled="form.processing" @click="closeEditor">Cancel</button>
                    <button class="cx-btn" type="button" :disabled="!form.url || busy" @click="save(true)">Test connection</button>
                    <button class="cx-btn is-primary" type="submit" :disabled="!form.url || busy">{{ form.processing ? 'Working…' : 'Save integration' }}</button>
                </div>
            </form>
            </div>
        </dialog>
        <IntegrationOverview :rows="integrationOverview" :busy="busy" @select="selectConnection" @test="testPlugin" @probe="probe" @remove="requestRemove" />
        <ConfirmDialog :open="!!pendingRemove" title="Remove integration?" confirm-label="Remove connection" danger :busy="busy"
            acknowledge="I understand that features using this connection may stop working." @close="!actionBusy && (pendingRemove = null)" @confirm="removeConnection">
            <p>Remove {{ pendingRemove?.name }} from Clubarr? This removes the selected connection settings only; it does not delete media, remote accounts or the remote service.</p>
            <p v-if="actionError" class="cx-notice is-fail" role="alert">{{ actionError }}</p>
        </ConfirmDialog>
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
.cx-integration-editor { max-height: calc(100dvh - 2rem); overflow-y: auto; overscroll-behavior: contain; }
.cx-integration-editor .cx-dialog-head { align-items: flex-start; }
.cx-integration-editor h2 { overflow-wrap: anywhere; min-width: 0; }
.cx-editor-actions { justify-content: flex-end; flex-wrap: wrap; }
@media (max-width: 480px) {
    .cx-integration-editor { width: calc(100% - 1rem); max-height: calc(100dvh - 1rem); }
    .cx-editor-actions > button { flex: 1 1 auto; }
}
</style>
