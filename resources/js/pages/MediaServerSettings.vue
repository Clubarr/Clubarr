<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowUpRight } from 'lucide-vue-next';
import { onMounted, onUnmounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, server: Object, types: Object,
    saveUrl: String, serverId: Number, dashboardUrl: String, plexUrl: String, plexName: String, plexPending: Boolean, requestSetupUrl: String, toolsUrl: String, usersUrl: String, testUrl: String, removeUrl: String,
});
const form = useForm({
    type: props.server?.type ?? 'jellyfin', name: props.server?.name ?? '', url: props.server?.url ?? '',
    public_url: props.server?.public_url ?? '', api_key: '', capacity: props.server?.capacity ?? null,
    is_enabled: props.server?.is_enabled ?? true,
});

const page = usePage();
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
const remove = useForm({});
const tools = useForm({ action: '', remote: [] });
let popup;
let timer;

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
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || 'The server request failed.');
    return result;
}

const plex = action => requestJson(props.plexUrl, {
    action,
    server: props.serverId ?? null,
    ...(action === 'find' && form.api_key ? { api_key: form.api_key } : {}),
});

async function poll() {
    if (!waiting.value) return;
    try {
        const result = await plex('check');
        if (result.name) {
            signedIn.value = result.name;
            waiting.value = false;
            popup?.close();
        } else if (waiting.value) {
            timer = setTimeout(poll, 3500);
        }
    } catch (error) {
        plexError.value = error.message;
        waiting.value = false;
    }
}

async function startPlex() {
    clearTimeout(timer);
    waiting.value = false;
    plexBusy.value = true;
    plexError.value = '';
    popup = window.open('about:blank', 'clubarr-plex', 'width=600,height=720');
    try {
        const { url } = await plex('start');
        if (!popup) {
            window.location.assign(url);
            return;
        }
        popup.location = url;
        waiting.value = true;
        timer = setTimeout(poll, 3500);
    } catch (error) {
        popup?.close();
        plexError.value = error.message;
    } finally {
        plexBusy.value = false;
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
    remoteError.value = '';
    try {
        remote.value = (await requestJson(props.usersUrl)).users;
    } catch (error) {
        remoteError.value = error.message;
    }
}

function run(action) {
    if (action === 'clean' && !window.confirm('Delete the selected users on this server? This cannot be undone.')) return;
    tools.action = action;
    tools.post(props.toolsUrl, { preserveScroll: true, onSuccess: () => { tools.reset('remote'); remote.value = null; } });
}

onMounted(() => { if (waiting.value) poll(); });
onUnmounted(() => { waiting.value = false; clearTimeout(timer); });

async function testConnection() {
    connectionNotice.value = '';
    connectionError.value = '';
    testing.value = true;
    try {
        const result = await requestJson(props.testUrl, { type: form.type, url: form.url, api_key: form.api_key });
        connectionNotice.value = `Connected to ${result.name} · ${result.libraries} libraries`;
    } catch (error) {
        connectionError.value = error.message;
    } finally {
        testing.value = false;
    }
}

function removeServer() {
    if (window.confirm('Remove this server and its access records from Clubarr? Users on the media server will be kept.')) remove.delete(props.removeUrl);
}

function save() {
    form.post(props.saveUrl, { onSuccess: () => { form.api_key = ''; } });
}
</script>

<template>
    <AppShell :title="server ? 'Server connection' : 'Add server'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div>
                <Link class="text-link" :href="dashboardUrl ?? urls.servers"><ArrowLeft :size="16" /> {{ dashboardUrl ? 'Server dashboard' : 'Media servers' }}</Link>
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
                <fieldset v-if="form.type === 'plex'" class="server-option">
                    <legend>Plex setup</legend>
                    <div class="row-actions">
                        <button class="button secondary" type="button" :disabled="plexBusy" @click="startPlex">Sign in with Plex</button>
                        <button class="button secondary" type="button" :disabled="plexBusy" @click="findPlex">Find Plex servers</button>
                    </div>
                    <p v-if="waiting" class="muted" role="status">Approve Clubarr in the Plex window.</p>
                    <p v-else-if="signedIn" role="status">Signed in as {{ signedIn }}. Leave the token field empty to use this sign-in.</p>
                    <p v-if="plexError" class="errors" role="alert">{{ plexError }}</p>
                    <ul v-if="found?.length" class="lines">
                        <li v-for="item in found" :key="item.uri">
                            <div><strong>{{ item.name }}</strong><span>{{ item.uri }}<template v-if="item.local"> · Local</template><template v-if="item.ms !== null"> · {{ item.ms }} ms</template></span></div>
                            <button class="button secondary" :disabled="!item.ok" type="button" @click="form.url = item.uri; if (!form.name) form.name = item.name">{{ item.ok ? 'Use' : 'Unreachable' }}</button>
                        </li>
                    </ul>
                    <p v-else-if="found" class="muted">No Plex servers found.</p>
                </fieldset>
                <label>Internal address<input v-model.trim="form.url" type="url" required placeholder="http://192.168.1.10:8096"></label>
                <label v-if="form.type !== 'plex'">Address members open<input v-model.trim="form.public_url" type="url" placeholder="Uses the internal address if empty"></label>
                <label>{{ form.type === 'plex' ? 'Plex owner token' : 'API key' }}
                    <input v-model="form.api_key" type="password" maxlength="500" autocomplete="off" :required="!server && (form.type !== 'plex' || !signedIn)"
                        :placeholder="server ? 'Leave empty to keep the current key' : undefined">
                </label>
                <label>Maximum members<input v-model.number="form.capacity" type="number" min="1" max="100000" placeholder="Unlimited"></label>
                <label class="checkbox-label"><input v-model="form.is_enabled" type="checkbox"> Enable invitations to this server</label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <p v-if="connectionNotice" role="status">{{ connectionNotice }}</p>
                <p v-if="connectionError" class="errors" role="alert">{{ connectionError }}</p>
                <button class="button secondary" type="button" :disabled="testing || !form.url" @click="testConnection">Test connection</button>
                <button class="button primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : (server ? 'Save server' : 'Connect and add server') }}</button>
            </form>
        </section>
        <section v-if="toolsUrl" id="server-tools" class="surface section">
            <h2>Server tools</h2>
            <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
            <div class="row-actions">
                <button class="button secondary" :disabled="tools.processing" @click="run('sync')">Sync libraries and member accounts</button>
                <button class="button secondary" :disabled="tools.processing" @click="loadUsers">Find unlinked users</button>
            </div>
            <p v-if="remoteError" class="errors" role="alert">{{ remoteError }}</p>
            <template v-if="remote?.length">
                <fieldset class="server-option library-list">
                    <legend>Users on this server without a Clubarr account</legend>
                    <label v-for="user in remote" :key="user.id" class="checkbox-label"><input v-model="tools.remote" type="checkbox" :value="user.id"> {{ user.name }} {{ user.email ? '· ' + user.email : '' }}</label>
                </fieldset>
                <div class="row-actions">
                    <button class="button secondary" :disabled="tools.processing || !tools.remote.length" @click="run('import')">Import selected</button>
                    <button class="button secondary danger" :disabled="tools.processing || !tools.remote.length" @click="run('clean')">Delete selected on server</button>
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
