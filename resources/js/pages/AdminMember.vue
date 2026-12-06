<script setup>
import { Deferred, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowUpRight, Mail, RefreshCw, Server } from 'lucide-vue-next';
import { onMounted, ref, watch } from 'vue';
import AdminExistingServerUser from '../components/AdminExistingServerUser.vue';
import AppShell from '../components/AppShell.vue';
import RequestAccess from '../components/RequestAccess.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, member: Object, groups: Array, canChangeRole: Boolean, roles: { type: Array, default: () => [] }, canEdit: { type: Boolean, default: true }, saveUrl: String, accessUrl: String, accounts: Array, events: Array, source: Object, watchStats: Object,
    passwordUrl: String, removeUrl: String, linkUrl: String, availableServers: Array, requestAccess: Object, requestRules: Object, requestOverrides: Array, requestAccessUrl: String, requestServers: Array });
const page = usePage();
onMounted(() => {
    const id = location.hash.slice(1);
    if (id === 'request-access' || /^server-account-\d+$/.test(id)) document.getElementById(id)?.focus();
});
const record = props.member;
const form = useForm({ name: record?.name ?? '', email: record?.email ?? '', password: '', is_admin: record?.is_admin ?? false, admin_role: record?.admin_role ?? 'admin', ends: record?.ends ?? '', max_streams: record?.max_streams ?? null, seerr_access: record?.seerr_access ?? false, request_limit: record?.request_limit ?? null, admin_note: record?.admin_note ?? '', groups: record?.groups ?? [], server: '', remote: '' });
function requestValues() {
    return {
        seerr_access: props.requestAccess?.allowed ?? false,
        request_limit: props.requestAccess?.limit ?? null,
        override_access: props.requestOverrides.includes('seerr_access'),
        override_limit: props.requestOverrides.includes('request_limit'),
    };
}
const requests = useForm(requestValues());
watch([
    () => props.requestAccess?.allowed, () => props.requestAccess?.limit,
    () => props.requestOverrides.includes('seerr_access'), () => props.requestOverrides.includes('request_limit'),
], () => requests.defaults(requestValues()).reset());
function saveRequests() {
    requests.post(props.requestAccessUrl, { preserveScroll: true });
}
function saveMember() {
    form.transform(({ seerr_access, request_limit, ...details }) => props.member ? details : { ...details, seerr_access, request_limit })
        .post(props.saveUrl, { preserveScroll: true, onFinish: () => form.reset('password') });
}

const access = useForm({ enabled: false });
const selections = ref({});
watch(() => props.accounts, accounts => {
    selections.value = Object.fromEntries(accounts.map(account => [
        account.id, selections.value[account.id] ?? useForm({ all: account.all, libraries: account.selected }),
    ]));
}, { immediate: true });

const serverAction = useForm({});
const selectedAccount = ref(null);
function runServerAction(account, url) {
    selectedAccount.value = account.id;
    serverAction.post(url, { preserveScroll: true, onFinish: () => { selectedAccount.value = null; } });
}

const tools = useForm({});
const link = useForm({ server: '', remote: '' });
function fillFromServer(user) {
    if (!user || props.member) return;
    if (!form.name) form.name = user.name;
    if (!form.email && user.email) form.email = user.email;
}

function changeAccess() {
    access.enabled = props.member.disabled;
    if (access.enabled || window.confirm('Disable this member’s access on all media servers?')) access.post(props.accessUrl, { preserveScroll: true });
}

function sendPassword() {
    if (window.confirm('Send a Clubarr password reset link to this member?')) tools.post(props.passwordUrl, { preserveScroll: true });
}

function removeAccess(url, message) {
    if (window.confirm(message)) tools.delete(url, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="member?.name ?? 'New account'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><Link class="text-link" :href="urls.members"><ArrowLeft :size="16" /> Members</Link><h1>{{ member?.name ?? 'New account' }}</h1></div>
            <button type="button" class="button secondary" v-if="accessUrl" :disabled="access.processing" @click="changeAccess">{{ member.disabled ? 'Enable access' : 'Disable access' }}</button>
        </header>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section v-if="member" class="surface section" aria-labelledby="server-access-heading">
            <div class="section-heading access-heading">
                <h2 id="server-access-heading"><Server :size="18" aria-hidden="true" /> Media server access</h2>
                <a v-if="requestAccess" href="#request-access" class="text-link">Request permission and quota <ArrowUpRight :size="15" aria-hidden="true" /></a>
            </div>
            <p v-if="!accounts.length" class="muted">No server accounts.</p>
            <ul v-else class="server-cards">
                <li v-for="account in accounts" :id="'server-account-' + account.id" :key="account.id" tabindex="-1" class="server-card">
                    <header class="server-card-head">
                        <div>
                            <span class="muted">{{ account.type }}</span>
                            <h3>{{ account.name }}</h3>
                            <p v-if="account.user" class="muted">{{ account.user }}</p>
                        </div>
                        <span class="pill" :class="{ good: ['active', 'confirmed'].includes(account.state), caution: !['active', 'confirmed'].includes(account.state) }">{{ account.status }}</span>
                    </header>
                    <dl class="server-facts">
                        <div v-if="account.remoteState"><dt>Access in Clubarr</dt><dd>{{ account.savedAccess }}</dd></div>
                        <div><dt>Libraries in Clubarr</dt><dd>{{ account.savedLibraries ?? 'Selection unknown' }}</dd></div>
                        <div v-if="account.remoteLibraries !== null"><dt>Libraries on the server</dt><dd>{{ account.remoteLibraries }}</dd></div>
                        <div v-if="account.lastCheck"><dt>Last checked</dt><dd>{{ account.lastCheck }} · {{ account.remoteState }}</dd></div>
                    </dl>
                    <p v-if="account.libraryDifference" class="difference">The server’s library permissions differ from the saved selection.</p>
                    <p v-if="account.accessDifference" class="difference">The account’s enabled status differs between Clubarr and the server.</p>
                    <p v-if="page.flash.serverNotice?.account === account.id" class="server-notice" role="status">{{ page.flash.serverNotice.text }}</p>
                    <div class="server-actions">
                        <button v-if="account.checkUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.checkUrl)"><RefreshCw :size="15" aria-hidden="true" /> {{ selectedAccount === account.id ? 'Working…' : 'Check this server' }}</button>
                        <button v-if="account.remindUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.remindUrl)"><Mail :size="15" aria-hidden="true" /> Email setup reminder</button>
                        <button v-if="account.replaceUrl" class="button primary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.replaceUrl)">Create new Silo link</button>
                        <button v-if="account.applyLibrariesUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.applyLibrariesUrl)">Apply Clubarr libraries to server</button>
                        <button v-if="account.copyLibrariesUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.copyLibrariesUrl)">Save server libraries in Clubarr</button>
                        <button v-if="account.syncAccessUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.syncAccessUrl)">Apply Clubarr access to server</button>
                        <Link v-if="account.inviteUrl" class="text-link" :href="account.inviteUrl">View invitation <ArrowUpRight :size="15" aria-hidden="true" /></Link>
                    </div>
                    <details class="server-management">
                        <summary>Manage access</summary>
                        <form v-if="account.saveUrl" class="settings-form" @submit.prevent="selections[account.id].post(account.saveUrl, { preserveScroll: true })">
                            <label class="checkbox-label"><input v-model="selections[account.id].all" type="checkbox"> Allow all libraries</label>
                            <p v-if="account.selectionUnknown" class="muted">Clubarr has no stored library selection for this account. Save only if you want to apply new permissions on the server.</p>
                            <div v-if="!selections[account.id].all" class="library-list">
                                <label v-for="library in account.libraries" :key="library.external_id"><input v-model="selections[account.id].libraries" type="checkbox" :value="library.external_id"> {{ library.name }}</label>
                            </div>
                            <p v-if="selections[account.id].errors.libraries" class="errors" role="alert">{{ selections[account.id].errors.libraries }}</p>
                            <button class="button secondary" :disabled="selections[account.id].processing">Save libraries</button>
                        </form>
                        <button class="button secondary danger" type="button" :disabled="tools.processing" @click="removeAccess(account.removeUrl, `Remove this member’s access to ${account.name}?`)">Remove server access</button>
                    </details>
                </li>
            </ul>
            <form v-if="availableServers.length" class="settings-form" @submit.prevent="link.post(linkUrl, { preserveScroll: true, onSuccess: () => link.reset() })">
                <h3>Link an existing server user</h3>
                <p class="muted">Add access this member already has on another server.</p>
                <AdminExistingServerUser :servers="availableServers" :form="link" />
                <ul v-if="link.hasErrors" class="errors" role="alert"><li v-for="(error, name) in link.errors" :key="name">{{ error }}</li></ul>
                <button type="submit" class="button secondary" :disabled="link.processing || !link.remote">Link user</button>
            </form>
        </section>
        <section v-if="member" class="surface section">
            <div class="section-heading"><h2>Membership</h2>
                <Link v-if="member.inactivityUrl" class="text-link" :href="member.inactivityUrl">Inactivity exception</Link>
            </div>
            <ul class="lines">
                <li><span>Joined</span><strong>{{ member.joined }}</strong></li>
                <li v-if="member.lastSignIn"><span>Last sign-in</span><strong>{{ member.lastSignIn }}</strong></li>
                <li v-if="member.lastPortalActivity"><span>Last visit to Clubarr</span><strong>{{ member.lastPortalActivity }}</strong></li>
                <li v-if="member.inactivePausedAt"><span>Paused for inactivity</span><strong>{{ member.inactivePausedAt }}</strong></li>
                <li v-if="member.lastWatched"><span>Last watched</span><strong>{{ member.lastWatched }}</strong></li>
                <li v-if="source"><span>Invitation</span><Link class="text-link" :href="source.url">{{ source.name }}{{ source.creator ? ' · ' + source.creator : '' }}</Link></li>
                <li v-if="member.groupNames.length"><span>Groups</span><strong>{{ member.groupNames.join(', ') }}</strong></li>
            </ul>
        </section>
        <RequestAccess v-if="requestAccess" :access="requestAccess" :settings-url="urls.requestSettings" :show-servers="false">
            <form class="settings-form" @submit.prevent="saveRequests">
                <label v-if="requestRules.seerr_access.length || requestOverrides.includes('seerr_access')" class="checkbox-label">
                    <input v-model="requests.override_access" type="checkbox"> Set request permission for this member
                </label>
                <p v-if="requestRules.seerr_access.length && !requests.override_access" class="muted">Permission from {{ requestRules.seerr_access.join(', ') }}.</p>
                <label class="checkbox-label">
                    <input v-model="requests.seerr_access" type="checkbox" :disabled="!!requestRules.seerr_access.length && !requests.override_access"> Allow requests
                </label>
                <label v-if="requestRules.request_limit.length || requestOverrides.includes('request_limit')" class="checkbox-label">
                    <input v-model="requests.override_limit" type="checkbox"> Set a weekly quota for this member
                </label>
                <p v-if="requestRules.request_limit.length && !requests.override_limit" class="muted">Quota from {{ requestRules.request_limit.join(', ') }}.</p>
                <label>Requests per week
                    <input v-model.number="requests.request_limit" type="number" min="0" max="1000" placeholder="Unlimited" :disabled="!!requestRules.request_limit.length && !requests.override_limit">
                </label>
                <p v-if="!requestRules.request_limit.length || requests.override_limit" class="muted">Leave blank for unlimited requests. Enter 0 to block new requests while keeping request history visible.</p>
                <ul v-if="requests.hasErrors" class="errors" role="alert"><li v-for="(error, name) in requests.errors" :key="name">{{ error }}</li></ul>
                <button class="button primary" :disabled="requests.processing || !requests.isDirty">Save request access</button>
            </form>
            <h3>Media access for shared requests</h3>
            <ul v-if="requestServers.length" class="lines">
                <li v-for="server in requestServers" :key="server.id">
                    <div>
                        <strong>{{ server.name }}</strong>
                        <span>{{ server.access }}</span>
                    </div>
                    <span class="pill" :class="{ good: !server.blockedBy && requestAccess.remaining !== 0 }">{{
                        server.blockedBy ?? (requestAccess.remaining === 0 ? 'Quota exhausted' : 'Can request')
                    }}</span>
                </li>
            </ul>
            <p v-else class="muted">No media servers configured.</p>
        </RequestAccess>
        <section class="surface section">
            <h2>{{ member ? 'Account details' : 'Add a member manually' }}</h2>
            <form class="settings-form" @submit.prevent="saveMember">
                <fieldset v-if="!member && availableServers.length" class="server-option settings-form">
                    <legend>Existing media server access (optional)</legend>
                    <p class="muted">Choose an account that already has access on the server. Clubarr links it without changing its server password or library permissions.</p>
                    <AdminExistingServerUser :servers="availableServers" :form="form" optional @select="fillFromServer" />
                </fieldset>
                <div class="form-grid">
                    <label>Name<input v-model.trim="form.name" required maxlength="100"></label>
                    <label>Email<input v-model.trim="form.email" type="email" required maxlength="190"></label>
                </div>
                <label v-if="!member">Clubarr password<input v-model="form.password" type="password" minlength="12" autocomplete="new-password" required></label>
                <fieldset v-if="canChangeRole" class="server-option">
                    <legend>Role</legend>
                    <label class="checkbox-label"><input v-model="form.is_admin" type="checkbox"> Admin account</label>
                    <label v-if="form.is_admin">Admin rights<select v-model="form.admin_role"><option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option></select></label>
                </fieldset>
                <div class="form-grid">
                    <label>Access ends<input v-model="form.ends" type="datetime-local"></label>
                    <label>Concurrent streams<input v-model.number="form.max_streams" type="number" min="1" max="50" placeholder="Unlimited"></label>
                </div>
                <template v-if="!member">
                    <label class="checkbox-label"><input v-model="form.seerr_access" type="checkbox"> Allow requests</label>
                    <label v-if="form.seerr_access">Requests per week<input v-model.number="form.request_limit" type="number" min="0" max="1000" placeholder="Unlimited"></label>
                </template>
                <fieldset v-if="groups.length" class="server-option"><legend>Groups</legend><label v-for="group in groups" :key="group.id" class="checkbox-label"><input v-model="form.groups" type="checkbox" :value="group.id"> {{ group.name }}</label></fieldset>
                <label>Private admin note<textarea v-model="form.admin_note" maxlength="5000" rows="3"></textarea></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
                <button class="button primary" :disabled="form.processing || (!member && !!form.server && !form.remote)">{{ member ? 'Save member' : (form.remote ? 'Create member and link access' : 'Create member') }}</button>
            </form>
        </section>
        <section v-if="member" class="surface section">
            <h2>Account actions</h2>
            <div class="row-actions">
                <button type="button" class="button secondary" :disabled="tools.processing" @click="sendPassword">Send password reset link</button>
                <button v-if="removeUrl" type="button" class="button secondary" :disabled="tools.processing" @click="removeAccess(removeUrl, 'Delete this Clubarr account and remove its access from all media servers?')">Delete account</button>
            </div>
        </section>
        <Deferred v-if="watchStats !== null" data="watchStats">
            <template #fallback><p class="muted" role="status">Loading viewing history…</p></template>
            <section v-if="watchStats" class="surface section">
                <h2>Viewing history</h2>
                <ul class="lines">
                    <li><span>Hours watched, last 7 days</span><strong>{{ watchStats.hours7 }}</strong></li>
                    <li><span>Hours watched, last 30 days</span><strong>{{ watchStats.hours30 }}</strong></li>
                    <li><span>Plays, last 30 days</span><strong>{{ watchStats.plays30 }}</strong></li>
                    <li v-for="(device, index) in watchStats.devices" :key="index"><strong>{{ device.device }}</strong><span>{{ device.player }}</span></li>
                </ul>
            </section>
        </Deferred>
        <div v-if="member" class="dashboard-grid">
            <section class="surface section"><h2>Recent requests</h2><ul v-if="member.requests.length" class="lines"><li v-for="entry in member.requests" :key="entry.id"><strong>{{ entry.title }}</strong><span class="pill">{{ entry.status }}</span></li></ul><p v-else class="muted">No requests.</p></section>
            <section class="surface section"><h2>Recent activity</h2><ul v-if="events.length" class="lines"><li v-for="entry in events" :key="entry.id"><strong>{{ entry.action }}</strong><span class="muted">{{ entry.when }}</span></li></ul><p v-else class="muted">No recent activity.</p></section>
        </div>
    </AppShell>
</template>

<style scoped>
.access-heading h2 { margin: 0; }
.server-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 25rem), 1fr)); gap: .85rem; margin: 0 0 1rem; padding: 0; list-style: none; }
.server-card { min-width: 0; border: 1px solid var(--line); border-radius: .75rem; background: var(--base); padding: 1rem; scroll-margin-top: 1.25rem; }
.server-card-head, .server-actions { display: flex; flex-wrap: wrap; align-items: flex-start; gap: .65rem; }
.server-card-head { justify-content: space-between; }
.server-card-head h3, .server-card-head p, .server-facts dd { overflow-wrap: anywhere; }
.server-facts { display: grid; gap: .4rem; margin: .8rem 0; }
.server-facts > div { display: grid; grid-template-columns: minmax(0, 9.5rem) minmax(0, 1fr); gap: .25rem .6rem; }
.server-facts dt { color: var(--quiet); font-size: .82rem; }
.server-facts dd { margin: 0; font-size: .86rem; }
.server-actions { align-items: center; margin: .75rem 0; }
.difference, .server-notice { margin-top: .6rem; padding: .6rem .75rem; border-inline-start: 2px solid var(--accent); background: var(--panel); font-size: .86rem; }
.server-management { padding-top: .7rem; border-top: 1px solid var(--line); }
.server-management summary { cursor: pointer; color: var(--quiet); font-size: .86rem; }
.server-management .settings-form, .server-management > button { margin-top: .75rem; }
@media (max-width: 34rem) {
    .server-facts > div { grid-template-columns: 1fr; }
}

</style>
