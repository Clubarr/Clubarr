<script setup>
import { Deferred, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { onMounted, ref, watch } from 'vue';
import AdminExistingServerUser from '../components/AdminExistingServerUser.vue';
import AppShell from '../components/AppShell.vue';
import RequestAccess from '../components/RequestAccess.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, member: Object, groups: Array, canChangeRole: Boolean, saveUrl: String, accessUrl: String, accounts: Array, events: Array, source: Object, watchStats: Object,
    passwordUrl: String, removeUrl: String, linkUrl: String, availableServers: Array, requestAccess: Object, requestRules: Object, requestOverrides: Array, requestAccessUrl: String, requestServers: Array });
const page = usePage();
onMounted(() => { if (location.hash === '#request-access') document.getElementById('request-access')?.focus(); });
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
                    <label v-if="form.is_admin">Admin rights<select v-model="form.admin_role"><option value="admin">Full admin</option><option value="moderator">Moderator</option></select></label>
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
            <h2>Media server access</h2>
            <p v-if="!accounts.length" class="muted">No server accounts.</p>
            <div v-for="account in accounts" :key="account.id" class="server-option">
                <h3>{{ account.name }}</h3><p class="muted">{{ account.user }} · {{ account.status }}</p>
                <form v-if="account.saveUrl" class="settings-form" @submit.prevent="selections[account.id].post(account.saveUrl, { preserveScroll: true })">
                    <label class="checkbox-label"><input v-model="selections[account.id].all" type="checkbox"> Allow all libraries</label>
                    <p v-if="account.selectionUnknown" class="muted">Clubarr has no stored library selection for this account. Save only if you want to apply new permissions on the server.</p>
                    <div v-if="!selections[account.id].all" class="library-list">
                        <label v-for="library in account.libraries" :key="library.external_id"><input v-model="selections[account.id].libraries" type="checkbox" :value="library.external_id"> {{ library.name }}</label>
                    </div>
                    <p v-if="selections[account.id].errors.libraries" class="errors" role="alert">{{ selections[account.id].errors.libraries }}</p>
                    <button class="button secondary" :disabled="selections[account.id].processing">Save libraries</button>
                </form>
                <button class="button secondary" type="button" :disabled="tools.processing" @click="removeAccess(account.removeUrl, `Remove this member’s access to ${account.name}?`)">Remove server access</button>
            </div>
            <form v-if="availableServers.length" class="settings-form" @submit.prevent="link.post(linkUrl, { preserveScroll: true, onSuccess: () => link.reset() })">
                <h3>Link an existing server user</h3>
                <p class="muted">Add access this member already has on another server.</p>
                <AdminExistingServerUser :servers="availableServers" :form="link" />
                <ul v-if="link.hasErrors" class="errors" role="alert"><li v-for="(error, name) in link.errors" :key="name">{{ error }}</li></ul>
                <button type="submit" class="button secondary" :disabled="link.processing || !link.remote">Link user</button>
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
