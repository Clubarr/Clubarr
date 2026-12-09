<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, ArrowUpRight, CheckCircle, CircleAlert } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import ServerProviderPicker from '../components/admin/ServerProviderPicker.vue';
import { connectionError as validateConnection, initialProvider, policyError, probeCurrent, providerDetails } from '../support/serverConnection.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, server: Object, types: Object,
    saveUrl: String, serverId: Number, siloSessionControl: Boolean, siloEventsEnabled: Boolean, tracearrOptionsUrl: String, dashboardUrl: String, plexUrl: String, plexName: String, plexPending: Boolean, requestSetupUrl: String, toolsUrl: String, usersUrl: String, testUrl: String, removeUrl: String,
});
const form = useForm({
    type: initialProvider(props.server, props.plexName, props.plexPending), name: props.server?.name ?? '', url: props.server?.url ?? '',
    public_url: props.server?.public_url ?? '', api_key: '', capacity: props.server?.capacity ?? null,
    is_enabled: props.server?.is_enabled ?? true,
    monitoring_source: props.server?.monitoring_source ?? 'auto', tracearr_server_id: props.server?.tracearr_server_id ?? '',
    silo_session_control: props.siloSessionControl ?? false, silo_events_enabled: props.siloEventsEnabled ?? false,
});

const page = usePage();
const monitoringOptions = ref([]);
const monitoringConfigured = ref(null);
const monitoringLoading = ref(false);
const monitoringError = ref('');
const suggestedMapping = computed(() => {
    const matches = monitoringOptions.value.filter(option => !option.assigned && option.name.toLowerCase() === form.name.trim().toLowerCase());
    return matches.length === 1 ? matches[0].id : null;
});
const signedIn = ref(props.plexName);
const waiting = ref(props.plexPending);
const plexBusy = ref(false);
const plexError = ref('');
const found = ref(null);
const remote = ref(null);
const remoteError = ref('');
const connectionNotice = ref('');
const connectionError = ref('');
const testing = ref(false);
const step = ref(props.server ? 2 : (props.plexName || props.plexPending ? 2 : 1));
const steps = ['Provider', 'Connection', 'Test connection', 'Review & access'];
const stepHeading = ref(null);
const wizardError = ref('');
const revision = ref(0);
const probe = ref(null);
const currentProbe = computed(() => probeCurrent(probe.value, revision.value));
const provider = computed(() => providerDetails[form.type] ?? {});
const busy = computed(() => testing.value || plexBusy.value || form.processing);
watch(() => [form.type, form.name, form.url, form.api_key, signedIn.value], () => {
    revision.value++;
    probe.value = null;
    connectionNotice.value = '';
    connectionError.value = '';
    wizardError.value = '';
}, { flush: 'sync' });

function chooseProvider(type) {
    if (type === form.type || busy.value) return;
    form.type = type;
    form.url = '';
    form.public_url = '';
    form.api_key = '';
    found.value = null;
    plexError.value = '';
}
function move(next) {
    step.value = next;
    wizardError.value = '';
    nextTick(() => stepHeading.value?.focus());
}
function advance() {
    if (busy.value) return;
    if (step.value === 1) {
        if (!Object.hasOwn(props.types, form.type)) { wizardError.value = 'Choose a supported provider.'; return; }
        move(2);
    } else if (step.value === 2) {
        const error = validateConnection(form, props.types, !!signedIn.value);
        if (error) { wizardError.value = error; return; }
        move(3);
    } else if (step.value === 3 && currentProbe.value) {
        move(4);
    }
}
const remove = useForm({});
const tools = useForm({ action: '', remote: [] });
let popup;
let timer;
let plexGeneration = 0;
let disposed = false;
let monitoringGeneration = 0;

async function requestJson(url, data) {
    const headers = { Accept: 'application/json' };
    const options = { headers };
    if (data) {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-TOKEN'] = page.props.csrfToken;
        options.method = 'POST';
        options.body = JSON.stringify(data);
    }
    const response = await fetch(url, options);
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.message || 'The server request failed.');
    return result;
}

async function loadMonitoringOptions() {
    if (!props.tracearrOptionsUrl || monitoringLoading.value) return;
    const generation = ++monitoringGeneration;
    monitoringLoading.value = true;
    monitoringError.value = '';
    try {
        const result = await requestJson(props.tracearrOptionsUrl + '?type=' + encodeURIComponent(form.type));
        if (disposed || generation !== monitoringGeneration) return;
        if (!Array.isArray(result.servers) || typeof result.configured !== 'boolean') throw new Error('Tracearr server discovery is unavailable.');
        monitoringOptions.value = result.servers;
        monitoringConfigured.value = result.configured;
    } catch (error) {
        if (!disposed && generation === monitoringGeneration) {
            monitoringOptions.value = [];
            monitoringConfigured.value = null;
            monitoringError.value = error.message || 'Tracearr server discovery is unavailable.';
        }
    } finally {
        if (!disposed && generation === monitoringGeneration) monitoringLoading.value = false;
    }
}

watch(() => form.type, () => {
    monitoringGeneration++;
    monitoringLoading.value = false;
    monitoringOptions.value = [];
    monitoringConfigured.value = null;
    monitoringError.value = '';
    if (!props.server) form.tracearr_server_id = '';
    if (props.server || step.value === 4) loadMonitoringOptions();
});
watch(step, value => { if (value === 4) loadMonitoringOptions(); });

const plex = action => requestJson(props.plexUrl, {
    action,
    server: props.serverId ?? null,
    ...(action === 'find' && form.api_key ? { api_key: form.api_key } : {}),
});

async function poll(generation = plexGeneration) {
    if (!waiting.value || disposed || generation !== plexGeneration) return;
    try {
        const result = await plex('check');
        if (disposed || generation !== plexGeneration) return;
        if (result.name) {
            signedIn.value = result.name;
            waiting.value = false;
            popup?.close();
        } else if (waiting.value) {
            timer = setTimeout(() => poll(generation), 3500);
        }
    } catch (error) {
        if (disposed || generation !== plexGeneration) return;
        plexError.value = error.message;
        waiting.value = false;
        signedIn.value = null;
    }
}

async function startPlex() {
    clearTimeout(timer);
    const generation = ++plexGeneration;
    waiting.value = false;
    signedIn.value = null;
    revision.value++;
    probe.value = null;
    connectionNotice.value = '';
    plexBusy.value = true;
    plexError.value = '';
    popup = window.open('about:blank', 'clubarr-plex', 'width=600,height=720');
    try {
        const { url } = await plex('start');
        if (disposed || generation !== plexGeneration) return;
        if (!popup) {
            window.location.assign(url);
            return;
        }
        popup.location = url;
        waiting.value = true;
        timer = setTimeout(() => poll(generation), 3500);
    } catch (error) {
        if (disposed || generation !== plexGeneration) return;
        popup?.close();
        plexError.value = error.message;
    } finally {
        if (!disposed && generation === plexGeneration) plexBusy.value = false;
    }
}

async function findPlex() {
    plexBusy.value = true;
    plexError.value = '';
    try {
        found.value = (await plex('find')).servers;
    } catch (error) {
        plexError.value = error.message;
    } finally {
        plexBusy.value = false;
    }
}

async function loadUsers() {
    if (!props.server?.is_enabled || tools.processing) return;
    remoteError.value = '';
    remote.value = null;
    tools.reset('remote');
    try {
        remote.value = (await requestJson(props.usersUrl)).users;
    } catch (error) {
        remoteError.value = error.message;
    }
}

function run(action) {
    if (!props.server?.is_enabled || tools.processing) return;
    if (action === 'clean' && !window.confirm('Delete the selected users on this server? This cannot be undone.')) return;
    tools.action = action;
    tools.post(props.toolsUrl, { preserveScroll: true, onSuccess: () => { tools.reset('remote'); remote.value = null; } });
}

onMounted(() => { if (waiting.value) poll(); if (props.server || step.value === 4) loadMonitoringOptions(); });
onUnmounted(() => { disposed = true; plexGeneration++; monitoringGeneration++; revision.value++; waiting.value = false; clearTimeout(timer); popup?.close(); });

async function testConnection() {
    if (testing.value || form.processing) return;
    if (!props.server) {
        const error = validateConnection(form, props.types, !!signedIn.value);
        if (error) { move(2); wizardError.value = error; return; }
    }
    connectionNotice.value = '';
    connectionError.value = '';
    probe.value = null;
    const startedRevision = revision.value;
    testing.value = true;
    try {
        const result = await requestJson(props.testUrl, { type: form.type, url: form.url, api_key: form.api_key });
        if (disposed || startedRevision !== revision.value) return;
        if (typeof result.name !== 'string' || !Number.isInteger(result.libraries) || result.libraries < 0) throw new Error('The server returned an incomplete connection test.');
        probe.value = { revision: startedRevision, name: result.name, version: result.version ?? null, libraries: result.libraries };
        connectionNotice.value = 'Connected to ' + result.name + ' · ' + result.libraries + ' libraries';
    } catch (error) {
        if (!disposed && startedRevision === revision.value) connectionError.value = error.message;
    } finally {
        if (!disposed) testing.value = false;
    }
}

function removeServer() {
    if (window.confirm('Remove this server and its access records from Clubarr? Users on the media server will be kept.')) remove.delete(props.removeUrl);
}

function save() {
    if (busy.value) return;
    if (!props.server) {
        if (step.value !== 4) return;
        const connection = validateConnection(form, props.types, !!signedIn.value);
        if (connection) { move(2); wizardError.value = connection; return; }
        if (!currentProbe.value) { move(3); wizardError.value = 'Test the current connection again before saving.'; return; }
        const policy = policyError(form);
        if (policy) { wizardError.value = policy; return; }
    }
    form.transform(data => ({ ...data, public_url: data.type === 'plex' && !props.server ? '' : data.public_url,
        capacity: data.capacity === '' ? null : data.capacity,
    })).post(props.saveUrl, {
        onSuccess: () => { form.api_key = ''; },
        onError: errors => {
            if (props.server) return;
            if (errors.type || errors.name || errors.url || errors.api_key) {
                revision.value++;
                probe.value = null;
                connectionNotice.value = '';
                move(errors.type ? 1 : 2);
            }
        },
    });
}
</script>

<template>
    <AppShell :title="server ? 'Server connection' : 'Add server'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto ms-connection">
            <Link class="text-link" :href="dashboardUrl ?? urls.servers"><ArrowLeft :size="16" aria-hidden="true" /> {{ dashboardUrl ? 'Server dashboard' : 'Media servers' }}</Link>
            <PageHeader eyebrow="Server management" :title="server ? server.name : 'Add media server'" :description="server ? 'Manage this server’s existing connection.' : 'Connect a media server in four guided steps.'">
                <Link v-if="requestSetupUrl" class="cx-btn" :href="requestSetupUrl">Request settings <ArrowUpRight :size="16" aria-hidden="true" /></Link>
            </PageHeader>
            <ol v-if="!server" class="ms-wizard-steps" aria-label="Connection setup progress">
                <li v-for="(label, index) in steps" :key="label" :class="{ 'is-current': step === index + 1, 'is-completed': step > index + 1 }" :aria-current="step === index + 1 ? 'step' : undefined">
                    <span><CheckCircle v-if="step > index + 1" :size="16" aria-hidden="true" /><template v-else>{{ index + 1 }}</template></span>{{ label }}
                </li>
            </ol>
            <section class="cx-panel ms-wizard-panel">
                <form class="ms-wizard-form" :novalidate="!server" @submit.prevent="save">
                    <h2 ref="stepHeading" tabindex="-1">{{ server ? 'Connection' : steps[step - 1] }}</h2>
                    <div v-if="!server && step === 1" class="ms-step">
                        <p class="cx-hint">Choose the provider you want Clubarr to manage.</p>
                        <ServerProviderPicker :types="types" :model-value="form.type" :disabled="busy" @update:model-value="chooseProvider" />
                    </div>
                    <div v-show="server || step === 2" class="ms-step">
                        <p v-if="!server" class="cx-hint">Enter the address Clubarr itself can reach and the required credential.</p>
                        <label v-if="server" class="cx-field">Server type<input :value="types[form.type]" readonly></label>
                        <label class="cx-field">Display name<input v-model.trim="form.name" maxlength="60" required autocomplete="off"></label>
                        <fieldset v-if="form.type === 'plex'" class="server-option">
                            <legend>Plex setup</legend>
                            <div class="cx-actions">
                                <button class="cx-btn" type="button" :disabled="busy" @click="startPlex">Sign in with Plex</button>
                                <button class="cx-btn" type="button" :disabled="busy" @click="findPlex">Find Plex servers</button>
                            </div>
                            <p v-if="waiting" class="cx-hint" role="status">Approve Clubarr in the Plex window.</p>
                            <p v-else-if="signedIn" role="status">Signed in as {{ signedIn }}. Leave the token field empty to use this sign-in.</p>
                            <p v-if="plexError" class="errors" role="alert">{{ plexError }}</p>
                            <ul v-if="found?.length" class="lines">
                                <li v-for="item in found" :key="item.uri">
                                    <div><strong>{{ item.name }}</strong><span>{{ item.uri }}<template v-if="item.local"> · Local</template><template v-if="item.ms !== null"> · {{ item.ms }} ms</template></span></div>
                                    <button class="cx-btn" :disabled="!item.ok || busy" type="button" @click="form.url = item.uri; if (!form.name) form.name = item.name">{{ item.ok ? 'Use' : 'Unreachable' }}</button>
                                </li>
                            </ul>
                            <p v-else-if="found" class="cx-hint">No Plex servers found.</p>
                        </fieldset>
                        <label class="cx-field">Internal address<input v-model.trim="form.url" type="url" required :placeholder="provider.placeholder" :disabled="busy"><small>Use a stable LAN address or a reachable hostname, including the port or base path if needed.</small></label>
                        <label class="cx-field">{{ provider.credential || 'API key' }}
                            <input v-model="form.api_key" type="password" maxlength="500" autocomplete="off" :required="!server && (form.type !== 'plex' || !signedIn)" :disabled="busy"
                                :placeholder="server ? 'Leave empty to keep the current key' : undefined">
                            <small>{{ provider.help }}</small>
                        </label>
                    </div>
                    <div v-if="!server && step === 3" class="ms-step">
                        <p class="cx-hint">Clubarr will contact the server and read its library list. No server or users are created by this test.</p>
                        <dl class="ms-review"><dt>Provider</dt><dd>{{ types[form.type] }}</dd><dt>Internal address</dt><dd>{{ form.url }}</dd></dl>
                        <button class="cx-btn" type="button" :disabled="busy" @click="testConnection">{{ testing ? 'Testing…' : (currentProbe ? 'Test again' : 'Test connection') }}</button>
                        <div v-if="currentProbe" class="cx-notice is-ok" role="status">
                            <CheckCircle :size="20" aria-hidden="true" />
                            <div><strong>Connection successful</strong><p>{{ probe.name }}<template v-if="probe.version"> · {{ probe.version }}</template></p><p>{{ probe.libraries }} libraries found</p></div>
                        </div>
                        <div v-if="connectionError" class="cx-notice is-fail" role="alert"><CircleAlert :size="20" aria-hidden="true" /><div>{{ connectionError }}<p>Check the address, credential and server connectivity, then try again.</p></div></div>
                    </div>
                    <div v-show="server || step === 4" class="ms-step">
                        <p v-if="!server" class="cx-hint">Set the member-facing address and access policy before saving.</p>
                        <label v-if="form.type !== 'plex'" class="cx-field">Address members open<input v-model.trim="form.public_url" type="url" placeholder="Uses the internal address if empty"><small>Use the address that is reachable by your members. The connection test checks only the internal address.</small></label>
                        <label class="cx-field">Maximum members<input v-model.number="form.capacity" type="number" min="1" max="100000" placeholder="Unlimited"><small>Active and pending accounts plus waitlist reservations count toward capacity.</small></label>
                        <label class="checkbox-label"><input v-model="form.is_enabled" type="checkbox"> Enable invitations to this server</label>
                        <fieldset class="server-option">
                            <legend>Monitoring source</legend>
                            <label class="cx-field">Live activity source<select v-model="form.monitoring_source">
                                <option value="auto">Auto — native first, Tracearr fallback</option>
                                <option value="native">Native API</option>
                                <option value="tracearr">Tracearr only</option>
                            </select></label>
                            <div class="cx-actions">
                                <button class="cx-btn" type="button" :disabled="monitoringLoading || busy" @click="loadMonitoringOptions">{{ monitoringLoading ? 'Discovering servers…' : 'Refresh Tracearr servers' }}</button>
                            </div>
                            <p v-if="monitoringError" class="errors" role="alert">{{ monitoringError }}</p>
                            <p v-else-if="monitoringConfigured === false" class="cx-hint">Configure Tracearr under Integrations first.</p>
                            <p v-else-if="monitoringConfigured && !monitoringOptions.length" class="cx-hint">No matching Tracearr servers found.</p>
                            <label class="cx-field">Tracearr server
                                <select v-model="form.tracearr_server_id" :disabled="busy || monitoringLoading">
                                    <option value="">Not linked</option>
                                    <option v-if="form.tracearr_server_id && !monitoringOptions.some(option => option.id === form.tracearr_server_id)" :value="form.tracearr_server_id">Saved server (not currently listed)</option>
                                    <option v-for="option in monitoringOptions" :key="option.id" :value="option.id" :disabled="option.assigned">{{ option.name }} · {{ option.status }}{{ option.assigned ? ' · Already linked' : option.id === suggestedMapping ? ' · Name matches' : '' }}</option>
                                </select>
                                <small>Confirm the matching server. A matching name is a suggestion, not proof of identity.</small>
                            </label>
                            <p class="cx-hint">Tracearr live observations are display-only. Finalized history is linked only by verified provider account IDs. Automatic controls still require native identity.</p>
                            <label v-if="form.type === 'silo'" class="checkbox-label"><input v-model="form.silo_events_enabled" type="checkbox"> Enable native Silo event-assisted monitoring (WebSocket)</label>
                            <label v-if="form.type === 'silo'" class="checkbox-label"><input v-model="form.silo_session_control" type="checkbox"> Enable native Silo session termination</label>
                            <p v-if="form.type === 'silo' && form.silo_session_control" class="cx-hint">Requires Silo admin:sessions:control and admin:monitor:read. Clubarr verifies durable revocation, not immediate player dismissal.</p>
                        </fieldset>
                        <div v-if="!server" class="ms-review-box">
                            <h3>Connection review</h3>
                            <dl class="ms-review">
                                <dt>Provider</dt><dd>{{ types[form.type] }}</dd>
                                <dt>Display name</dt><dd>{{ form.name }}</dd>
                                <dt>Internal address</dt><dd>{{ form.url }}</dd>
                                <dt>Member address</dt><dd>{{ form.type === 'plex' ? 'Plex app' : (form.public_url || form.url) }}</dd>
                                <dt>Credential</dt><dd>{{ form.api_key.trim() ? 'Provided (hidden)' : 'Plex sign-in' }}</dd>
                                <dt>Connection</dt><dd>{{ currentProbe ? 'Tested successfully' : 'Test required' }}</dd>
                                <dt>Libraries found</dt><dd>{{ currentProbe ? probe.libraries : 'Not tested' }}</dd>
                                <dt>Capacity</dt><dd>{{ form.capacity === null || form.capacity === '' ? 'Unlimited' : form.capacity }}</dd>
                                <dt>Invitations</dt><dd>{{ form.is_enabled ? 'Enabled' : 'Disabled' }}</dd>
                            </dl>
                            <p class="cx-hint">Clubarr validates the connection again on save. Library access for individual users is configured separately.</p>
                        </div>
                    </div>
                    <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                    <p v-if="wizardError" class="errors" role="alert">{{ wizardError }}</p>
                    <template v-if="server">
                        <p v-if="connectionNotice" role="status">{{ connectionNotice }}</p>
                        <p v-if="connectionError" class="errors" role="alert">{{ connectionError }}</p>
                        <div class="cx-actions"><button class="cx-btn" type="button" :disabled="busy || !form.url" @click="testConnection">{{ testing ? 'Testing…' : 'Test connection' }}</button><button class="cx-btn is-primary" :disabled="busy">{{ form.processing ? 'Saving…' : 'Save server' }}</button></div>
                    </template>
                    <div v-else class="ms-wizard-actions">
                        <button v-if="step > 1" type="button" class="cx-btn" :disabled="busy" @click="move(step - 1)"><ArrowLeft :size="16" aria-hidden="true" /> Back</button>
                        <Link v-else :href="urls.servers" class="cx-btn">Cancel</Link>
                        <button v-if="step < 4" type="button" class="cx-btn is-primary" :disabled="busy || (step === 3 && !currentProbe)" @click="advance">Continue <ArrowRight :size="16" aria-hidden="true" /></button>
                        <button v-else type="submit" class="cx-btn is-primary" :disabled="busy || !currentProbe">{{ form.processing ? 'Saving…' : 'Connect and add server' }}</button>
                    </div>
                </form>
            </section>
        </div>
        <section v-if="toolsUrl" id="server-tools" class="surface section">
            <p v-if="!server?.is_enabled" class="cx-hint">Enable and save this server before using maintenance tools.</p>
            <h2>Server tools</h2>
            <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
            <div class="row-actions">
                <button class="button secondary" :disabled="!server?.is_enabled || tools.processing" @click="run('sync')">Sync libraries and member accounts</button>
                <button class="button secondary" :disabled="!server?.is_enabled || tools.processing" @click="loadUsers">Find unlinked users</button>
            </div>
            <p v-if="remoteError" class="errors" role="alert">{{ remoteError }}</p>
            <template v-if="remote?.length">
                <fieldset class="server-option library-list">
                    <legend>Users on this server without a Clubarr account</legend>
                    <label v-for="user in remote" :key="user.id" class="checkbox-label"><input v-model="tools.remote" type="checkbox" :value="user.id"> {{ user.name }} {{ user.email ? '· ' + user.email : '' }}</label>
                </fieldset>
                <div class="row-actions">
                    <button class="button secondary" :disabled="!server?.is_enabled || tools.processing || !tools.remote.length" @click="run('import')">Import selected</button>
                    <button class="button secondary danger" :disabled="!server?.is_enabled || tools.processing || !tools.remote.length" @click="run('clean')">Delete selected on server</button>
                </div>
            </template>
            <p v-else-if="remote" class="muted">No unlinked users found.</p>
            <ul v-if="page.flash.imports?.length" class="lines">
                <li v-for="(row, index) in page.flash.imports" :key="index">
                    <div><strong>{{ row.username }}</strong><span>{{ row.result }}</span></div>
                    <label v-if="row.link" class="muted">Personal claim link<input :value="row.link" readonly @focus="$event.target.select()"></label>
                </li>
            </ul>
            <p v-for="(error, name) in tools.errors" :key="name" class="errors" role="alert">{{ error }}</p>
        </section>
        <section v-if="removeUrl" class="surface section">
            <h2>Remove server</h2>
            <p class="muted">Removes this server’s links and access records from Clubarr. Media server users stay on the server.</p>
            <button type="button" class="button secondary danger" :disabled="remove.processing" @click="removeServer">Remove from Clubarr</button>
        </section>
    </AppShell>
</template>

<style scoped>
.ms-connection { display: grid; gap: 1rem; min-width: 0; }
.ms-wizard-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); list-style: none; padding: 0; margin: 0; gap: .5rem; }
.ms-wizard-steps li { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; padding: .6rem; color: var(--cx-muted); font-size: .8rem; border-bottom: 2px solid var(--cx-line); overflow-wrap: anywhere; }
.ms-wizard-steps li > span { display: grid; place-items: center; width: 1.65rem; height: 1.65rem; border: 1px solid var(--cx-line); border-radius: 50%; flex: none; }
.ms-wizard-steps .is-current { color: var(--cx-text); font-weight: 650; border-color: var(--cx-accent); }
.ms-wizard-steps .is-completed { border-color: var(--cx-ok); }
.ms-wizard-steps .is-completed > span { color: var(--cx-ok); }
.ms-wizard-panel { min-width: 0; }
.ms-wizard-form { display: grid; gap: 1.1rem; padding: clamp(.85rem, 3vw, 1.5rem); max-width: 58rem; }
.ms-wizard-form h2 { margin: 0; }
.ms-step { display: grid; gap: .9rem; min-width: 0; }
.ms-step p { margin: 0; overflow-wrap: anywhere; }
.ms-step .cx-notice { overflow-wrap: anywhere; }
.ms-wizard-actions { display: flex; justify-content: space-between; gap: .65rem; flex-wrap: wrap; border-top: 1px solid var(--cx-line); padding-top: 1rem; }
.ms-wizard-actions .cx-btn { min-height: 2.75rem; }
.ms-review-box { border: 1px solid var(--cx-line); border-radius: .65rem; padding: .9rem; display: grid; gap: .65rem; }
.ms-review { display: grid; grid-template-columns: minmax(7rem, 1fr) minmax(0, 2fr); gap: .5rem; margin: 0; font-size: .84rem; }
.ms-review dt { color: var(--cx-muted); }
.ms-review dd { margin: 0; overflow-wrap: anywhere; min-width: 0; font-weight: 550; }
@media (max-width: 520px) { .ms-wizard-steps li { flex-direction: column; align-items: flex-start; font-size: .72rem; padding: .35rem; } .ms-wizard-actions .cx-btn { flex: 1 1 7rem; } }
</style>
