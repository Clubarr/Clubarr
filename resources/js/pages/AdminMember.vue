<script setup>
import { Deferred, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowUpRight, Mail, RefreshCw, Server } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import AdminExistingServerUser from '../components/AdminExistingServerUser.vue';
import AppShell from '../components/AppShell.vue';
import RequestAccess from '../components/RequestAccess.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, member: Object, groups: Array, canChangeRole: Boolean, roles: { type: Array, default: () => [] }, canEdit: { type: Boolean, default: true }, saveUrl: String, accessUrl: String, accounts: Array, events: Array, source: Object, watchStats: Object,
    passwordUrl: String, removeUrl: String, linkUrl: String, availableServers: Array, requestAccess: Object, requestRules: Object, requestOverrides: Array, requestAccessUrl: String, requestServers: Array, profileOverview: Object, groupPolicy: Object, lifecycle: Object });
const page = usePage();
const policyRows = computed(() => props.groupPolicy ? [
    { key: 'noEnd', label: 'No access end date', ...props.groupPolicy.noEnd },
    { key: 'streams', label: 'Concurrent streams', ...props.groupPolicy.streams },
    { key: 'quota', label: 'Weekly request quota', ...props.groupPolicy.quota },
    { key: 'requests', label: 'Request permission', ...props.groupPolicy.requests },
] : []);
const policySources = { member: 'Member setting', group: 'Group default', override: 'Individual override' };
function policyValue(row, value, isDefault = false) {
    if (value === null) return isDefault ? 'Not set by groups' : 'Unlimited';
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    return String(value);
}
const membershipLabels = { enabled: 'Enabled', expired: 'Expired', disabled: 'Suspended' };
const quotaLabels = { not_allowed: 'Not allowed', inactive: 'Membership inactive', no_access: 'No linked active access', no_destination: 'No request destination', quota_exhausted: 'Quota exhausted', enabled: 'Enabled' };
const quotaLabel = computed(() => {
    if (!props.requestAccess) return 'Unavailable';
    if (!props.requestAccess.allowed) return 'Not allowed';
    if (props.requestAccess.remaining === null) return 'Unlimited';
    return `${props.requestAccess.remaining} of ${props.requestAccess.limit} left`;
});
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
function selectRenewal(preset) {
    if (!props.canEdit || !props.lifecycle?.renewalAllowed) return;
    form.ends = preset.ends;
    document.getElementById('member-end-date')?.focus();
}

function saveMember() {
    if (props.member && form.ends !== (props.member.ends ?? '')) {
        const date = form.ends ? form.ends.replace('T', ' ') : 'No end date';
        if (!window.confirm(`Save member details and change access end to ${date}? Existing group rules still apply. A suspended membership stays suspended; renewing expired access may restore server accounts.`)) return;
    }
    form.transform(({ seerr_access, request_limit, ...details }) => props.member ? details : { ...details, seerr_access, request_limit })
        .post(props.saveUrl, { preserveScroll: true, onFinish: () => form.reset('password') });
}

const access = useForm({ enabled: false });
const selections = ref({});
const selectionRevisions = new Map();
const libraryScopes = { unknown: 'Unknown selection', all: 'All libraries', restricted: 'Restricted libraries' };
const libraryModes = { remote: 'Changes the server and saved selection', saved: 'Changes the saved selection only', unavailable: 'Editing unavailable' };
watch(() => props.accounts, accounts => {
    const next = Object.fromEntries(accounts.map(account => {
        const revision = account.libraryRevision;
        const selection = selections.value[account.id];
        const same = selectionRevisions.get(account.id) === revision;
        selectionRevisions.set(account.id, revision);
        return [account.id, same && selection ? selection : useForm({ all: account.selectionUnknown ? false : account.all, libraries: [...account.selected], revision: account.libraryRevision })];
    }));
    for (const id of selectionRevisions.keys()) {
        if (!Object.hasOwn(next, id)) selectionRevisions.delete(id);
    }
    selections.value = next;
}, { immediate: true });

function selectedLibraryNames(account) {
    const ids = selections.value[account.id].libraries;
    return account.libraries.filter(library => ids.includes(library.external_id)).map(library => library.name);
}

function validLibrarySelection(account) {
    const selection = selections.value[account.id];
    return selection.all || (selection.libraries.length > 0 && selectedLibraryNames(account).length === selection.libraries.length);
}

function saveLibraries(account) {
    if (!props.canEdit || !account.saveUrl || !validLibrarySelection(account)) return;
    const selection = selections.value[account.id];
    const scope = selection.all ? 'All libraries' : selectedLibraryNames(account).join(', ');
    if (window.confirm(`Apply library selection for ${account.name}: ${scope}? ${libraryModes[account.libraryEditMode]}.`)) {
        selection.post(account.saveUrl, { preserveScroll: true });
    }
}


const serverAction = useForm({});
const selectedAccount = ref(null);
function runServerAction(account, url) {
    selectedAccount.value = account.id;
    serverAction.post(url, { preserveScroll: true, onFinish: () => { selectedAccount.value = null; } });
}

const tools = useForm({});
const link = useForm({ server: '', remote: '' });
const linkCandidate = ref(null);

function linkExisting() {
    const candidate = linkCandidate.value;
    const server = props.availableServers.find(item => item.id === link.server);
    if (!props.canEdit || !candidate || candidate.id !== link.remote || !server || link.processing) return;
    if (!window.confirm(`Link ${candidate.name} on ${server.name} to ${props.member.name}? Existing server accounts will remain linked.`)) return;
    link.post(props.linkUrl, { preserveScroll: true, onSuccess: () => { link.reset(); linkCandidate.value = null; } });
}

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
            <button type="button" class="button secondary" v-if="canEdit && accessUrl" :disabled="access.processing" @click="changeAccess">{{ member.disabled ? 'Enable access' : 'Disable access' }}</button>
        </header>
        <section v-if="profileOverview" class="surface section profile-overview" aria-labelledby="profile-overview-heading">
            <div class="section-heading">
                <div><p class="eyebrow">Member Dashboard</p><h2 id="profile-overview-heading">Membership overview</h2></div>
                <span class="pill" :class="{ good: profileOverview.state === 'enabled' }">{{ membershipLabels[profileOverview.state] }}</span>
            </div>
            <p v-if="!canEdit" class="muted" role="status">Read-only access. You can review this member but cannot change the account.</p>
            <div class="profile-metrics">
                <div class="profile-metric"><span class="muted">Access ends</span><strong>{{ member.ends ? member.ends.replace('T', ' ') : 'No end date' }}</strong><small v-if="profileOverview.expiring" class="muted">Expiring in the next 7 days</small><small v-else class="muted">Saved membership date</small></div>
                <div class="profile-metric"><span class="muted">Eligible server accounts</span><strong>{{ profileOverview.eligibleAccounts }} / {{ profileOverview.accounts.total }}</strong><small class="muted">Enabled member and active account on enabled server</small></div>
                <div class="profile-metric"><span class="muted">Weekly request quota</span><strong>{{ quotaLabel }}</strong><small class="muted">{{ quotaLabels[requestAccess?.state] ?? 'Unavailable' }}</small></div>
                <div class="profile-metric"><span class="muted">Concurrent streams</span><strong>{{ member.max_streams ?? 'Unlimited' }}</strong><small class="muted">Saved member limit</small></div>
            </div>
            <div class="profile-account-counts" aria-label="Saved media account states">
                <span>Active: <strong>{{ profileOverview.accounts.active }}</strong></span>
                <span>Pending: <strong>{{ profileOverview.accounts.pending }}</strong></span>
                <span>Disabled accounts: <strong>{{ profileOverview.accounts.disabled }}</strong></span>
                <span>Disabled servers: <strong>{{ profileOverview.accounts.serverDisabled }}</strong></span>
            </div>
            <p class="muted profile-note">Saved account status is not a live health, library or playback check. Stream limits depend on configured monitoring and provider capabilities.</p>
            <nav class="profile-nav" aria-label="Member profile sections">
                <a class="text-link" href="#server-access-heading">Server access</a>
                <a v-if="requestAccess" class="text-link" href="#request-access">Requests</a>
                <a class="text-link" href="#membership-heading">Membership</a>
                <a v-if="lifecycle" class="text-link" href="#lifecycle-heading">Lifecycle</a>
                <a v-if="groupPolicy" class="text-link" href="#group-policy-heading">Groups &amp; policies</a>
                <a class="text-link" href="#account-details-heading">Account details</a>
                <a class="text-link" href="#recent-member-activity">Recent activity</a>
            </nav>
        </section>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section v-if="member" class="surface section" aria-labelledby="server-access-heading">
            <div class="section-heading access-heading">
                <h2 id="server-access-heading"><Server :size="18" aria-hidden="true" /> Access Manager</h2>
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
                        <span class="pill" :class="{ good: ['active', 'confirmed'].includes(account.state), caution: !['active', 'confirmed'].includes(account.state) }">{{ account.state === 'confirmed' ? 'Last check: access confirmed' : account.status }}</span>
                    </header>
                    <dl class="server-facts">
                        <div><dt>Access in Clubarr</dt><dd>{{ account.savedAccess }}</dd></div>
                        <div><dt>Libraries in Clubarr</dt><dd>{{ account.savedLibraries === libraryScopes[account.libraryScope] ? account.savedLibraries : [libraryScopes[account.libraryScope], account.savedLibraries ?? 'Not recorded'].filter(Boolean).join(' · ') }}</dd></div>
                        <div v-if="account.lastCheck"><dt>Last checked</dt><dd>{{ account.lastCheck }}</dd></div>
                    </dl>
                    <details class="server-observation">
                        <summary>Library &amp; observation details</summary>
                        <dl class="server-facts">
                            <div><dt>Stored catalogue</dt><dd>{{ account.catalogueCount }} libraries</dd></div>
                            <div><dt>Library changes</dt><dd>{{ libraryModes[account.libraryEditMode] }}</dd></div>
                            <div v-if="account.remoteLibraries !== null"><dt>Libraries on the server</dt><dd>{{ account.remoteLibraries }}</dd></div>
                            <div v-if="account.lastCheck"><dt>Last observed state</dt><dd>{{ account.remoteState }}</dd></div>
                        </dl>
                    </details>
                    <p v-if="account.missingLibraryCount" class="difference">{{ account.missingLibraryCount }} saved library selections are missing from the stored catalogue. Review the selection before changing access.</p>
                    <p v-if="account.libraryDifference" class="difference">The server’s library permissions differ from the saved selection.</p>
                    <p v-if="account.accessDifference" class="difference">The account’s enabled status differs between Clubarr and the server.</p>
                    <p v-if="page.flash.serverNotice?.account === account.id" class="server-notice" role="status">{{ page.flash.serverNotice.text }}</p>
                    <div class="server-actions">
                        <button v-if="canEdit && account.checkUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.checkUrl)"><RefreshCw :size="15" aria-hidden="true" /> {{ selectedAccount === account.id ? 'Working…' : 'Check this server' }}</button>
                        <button v-if="canEdit && account.remindUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.remindUrl)"><Mail :size="15" aria-hidden="true" /> Email setup reminder</button>
                        <button v-if="canEdit && account.replaceUrl" class="button primary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.replaceUrl)">Create new Silo link</button>
                        <button v-if="canEdit && account.applyLibrariesUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.applyLibrariesUrl)">Apply Clubarr libraries to server</button>
                        <button v-if="canEdit && account.copyLibrariesUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.copyLibrariesUrl)">Save server libraries in Clubarr</button>
                        <button v-if="canEdit && account.syncAccessUrl" class="button secondary" type="button" :disabled="serverAction.processing" @click="runServerAction(account, account.syncAccessUrl)">Apply Clubarr access to server</button>
                        <Link v-if="account.inviteUrl" class="text-link" :href="account.inviteUrl">View invitation <ArrowUpRight :size="15" aria-hidden="true" /></Link>
                    </div>
                    <details v-if="canEdit" class="server-management">
                        <summary>Manage access</summary>
                        <form v-if="account.saveUrl" class="settings-form" @submit.prevent="saveLibraries(account)">
                            <label class="checkbox-label"><input v-model="selections[account.id].all" type="checkbox"> Allow all libraries</label>
                            <p v-if="account.selectionUnknown" class="muted">Clubarr has no stored library selection for this account. Explicitly choose all libraries or select the libraries to allow.</p>
                            <div v-if="!selections[account.id].all" class="library-list">
                                <label v-for="library in account.libraries" :key="library.external_id"><input v-model="selections[account.id].libraries" type="checkbox" :value="library.external_id"> {{ library.name }}</label>
                            </div>
                            <p v-if="selections[account.id].errors.libraries" class="errors" role="alert">{{ selections[account.id].errors.libraries }}</p>
                            <div class="library-review" aria-label="Proposed library selection">
                                <strong>Proposed selection</strong>
                                <span>{{ selections[account.id].all ? 'All libraries (including future libraries)' : selectedLibraryNames(account).join(', ') || 'No libraries selected' }}</span>
                                <small class="muted">{{ libraryModes[account.libraryEditMode] }}</small>
                                <button v-if="!selections[account.id].all && account.missingLibraryCount" type="button" class="text-link" @click="selections[account.id].libraries = selections[account.id].libraries.filter(id => account.libraries.some(library => library.external_id === id))">Remove unavailable selections from draft</button>
                            </div>
                            <button class="button secondary" :disabled="selections[account.id].processing || !validLibrarySelection(account)">Review and save libraries</button>
                        </form>
                        <button class="button secondary danger" type="button" :disabled="tools.processing" @click="removeAccess(account.removeUrl, `Remove this member’s access to ${account.name}? This may delete the remote user on that server. Other linked servers are not selected.`)">Remove server access</button>
                    </details>
                </li>
            </ul>
            <form v-if="canEdit && availableServers.length" class="settings-form" @submit.prevent="linkExisting">
                <h3>Import &amp; migration</h3>
                <p class="muted">Link an existing account on a destination server. Only servers without an existing account for this member are offered.</p>
                <div class="migration-guide">
                    <strong>Move access in stages</strong>
                    <ol>
                        <li>Create or arrange the destination account on its media server.</li>
                        <li>Link that existing account below and check its access and library permissions.</li>
                        <li>Verify playback with the member before deciding whether to remove the original account.</li>
                    </ol>
                    <p class="muted">Linking does not migrate media, passwords, watch history or library assignments. Original accounts are retained. Removing server access is a separate, potentially destructive action.</p>
                    <p v-if="lifecycle?.suspended || lifecycle?.expired" class="muted">This membership is suspended or expired. Linking an existing account does not guarantee its remote access is disabled; review and reconcile access explicitly.</p>
                    <Link v-if="urls.servers" :href="urls.servers" class="text-link">Media servers and bulk import</Link>
                </div>
                <AdminExistingServerUser :servers="availableServers" :form="link" @select="linkCandidate = $event" />
                <ul v-if="link.hasErrors" class="errors" role="alert"><li v-for="(error, name) in link.errors" :key="name">{{ error }}</li></ul>
                <button type="submit" class="button secondary" :disabled="link.processing || !link.remote || !linkCandidate">Review and link user</button>
            </form>
        </section>
        <section v-if="member" class="surface section">
            <div class="section-heading"><h2 id="membership-heading">Membership</h2>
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
        <section v-if="lifecycle" class="surface section" aria-labelledby="lifecycle-heading">
            <div class="section-heading"><h2 id="lifecycle-heading">Membership lifecycle</h2>
                <Link v-if="member.inactivityUrl" class="text-link" :href="member.inactivityUrl">Manage inactivity rules</Link>
            </div>
            <div class="lifecycle-grid">
                <article class="policy-card">
                    <h3>Access and renewal</h3>
                    <dl class="server-facts">
                        <div><dt>Suspended</dt><dd>{{ lifecycle.suspended ? 'Yes' : 'No' }}</dd></div>
                        <div><dt>Expired</dt><dd>{{ lifecycle.expired ? 'Yes' : 'No' }}</dd></div>
                        <div><dt>Suspended since</dt><dd>{{ lifecycle.suspendedAt ?? 'Not recorded' }}</dd></div>
                        <div><dt>Expiry warning</dt><dd>{{ lifecycle.expiryWarnedAt ?? 'Not recorded' }}</dd></div>
                    </dl>
                    <p v-if="lifecycle.suspended" class="muted">Renewing the date does not lift a membership suspension. Review access separately.</p>
                    <p v-if="lifecycle.groupNoEnd" class="muted">A group supplies open-ended access. Review group policies instead of adding a renewal date.</p>
                    <p v-else-if="!member.ends" class="muted">Access has no end date. No renewal is required.</p>
                    <template v-if="canEdit && lifecycle.renewalAllowed">
                        <p class="muted">Select a renewal date based on the saved end date, or today if it has expired. This only changes the account form; review and save it to apply.</p>
                        <div class="row-actions">
                            <button v-for="preset in lifecycle.renewalPresets" :key="preset.days" type="button" class="button secondary" @click="selectRenewal(preset)">+{{ preset.days }} days</button>
                        </div>
                        <p v-if="form.ends !== (member.ends ?? '')" class="difference" role="status">Proposed end: {{ form.ends ? form.ends.replace('T', ' ') : 'No end date' }} · Not saved</p>
                    </template>
                </article>
                <article class="policy-card">
                    <h3>Inactivity and protection</h3>
                    <dl class="server-facts">
                        <div><dt>Inactivity pause recorded</dt><dd>{{ lifecycle.inactivityPaused ? 'Yes' : 'No' }}</dd></div>
                        <div><dt>Inactivity warning</dt><dd>{{ lifecycle.inactivityWarnedAt ?? 'Not recorded' }}</dd></div>
                        <div><dt>Membership exemption or grace</dt><dd>{{ lifecycle.inactivityProtected ? 'Yes' : 'No' }}</dd></div>
                        <div><dt>Grace until</dt><dd>{{ lifecycle.graceUntil ?? 'Not recorded' }}</dd></div>
                        <div v-if="lifecycle.exemptGroups.length"><dt>Exempt groups</dt><dd>{{ lifecycle.exemptGroups.join(', ') }}</dd></div>
                        <div v-if="lifecycle.selfPausedUntil"><dt>Self-pause until</dt><dd>{{ lifecycle.selfPausedUntil }}</dd></div>
                    </dl>
                    <p class="muted">Saved membership evidence only. Server-specific inactivity policies and live activity are evaluated separately by the existing automation.</p>
                </article>
            </div>
        </section>
        <section v-if="groupPolicy" class="surface section" aria-labelledby="group-policy-heading">
            <div class="section-heading"><h2 id="group-policy-heading">Groups &amp; policies</h2></div>
            <p class="muted">Saved rules are shown separately from the defaults supplied by the current groups. Request overrides take precedence; other group rules can replace individual values when applied.</p>
            <div class="policy-grid">
                <article v-for="row in policyRows" :key="row.key" class="policy-card">
                    <div class="section-heading"><h3>{{ row.label }}</h3><span class="pill">{{ policySources[row.source] }}</span></div>
                    <dl class="server-facts">
                        <div><dt>Saved value</dt><dd><strong>{{ policyValue(row, row.value) }}</strong></dd></div>
                        <div><dt>Group default</dt><dd>{{ policyValue(row, row.default, true) }}</dd></div>
                        <div v-if="row.groups.length"><dt>Setting groups</dt><dd>{{ row.groups.join(', ') }}</dd></div>
                    </dl>
                    <p v-if="row.mismatch" class="difference">Saved value differs from the current group default. Review before applying changes.</p>
                </article>
            </div>
            <p class="muted">Removing a group rule does not automatically undo values previously saved to a member. These rules do not prove remote enforcement.</p>
        </section>
        <RequestAccess v-if="requestAccess" :access="requestAccess" :settings-url="urls.requestSettings" :show-servers="false">
            <form v-if="canEdit" class="settings-form" @submit.prevent="saveRequests">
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
            <h2 id="account-details-heading">{{ member ? 'Account details' : 'Add a member manually' }}</h2>
            <form class="settings-form" @submit.prevent="canEdit && saveMember()">
                <fieldset :disabled="!canEdit" class="profile-edit-fields">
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
                    <label>Access ends<input id="member-end-date" v-model="form.ends" type="datetime-local"></label>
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
                </fieldset>
            </form>
        </section>
        <section v-if="member && canEdit" class="surface section">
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
            <section class="surface section"><h2 id="recent-member-activity">Recent activity</h2><ul v-if="events.length" class="lines"><li v-for="entry in events" :key="entry.id"><strong>{{ entry.action }}</strong><span class="muted">{{ entry.when }}</span></li></ul><p v-else class="muted">No recent activity.</p></section>
        </div>
    </AppShell>
</template>

<style scoped>
.migration-guide { display: grid; gap: .55rem; padding: .8rem; border: 1px solid var(--line); border-radius: .65rem; overflow-wrap: anywhere; }
.migration-guide ol { padding-inline-start: 1.25rem; margin: 0; }
.lifecycle-grid, .policy-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; }
.policy-card { border: 1px solid var(--line); border-radius: .75rem; padding: .85rem; overflow-wrap: anywhere; }
.policy-card h3 { margin: 0; font-size: .95rem; }
.profile-overview { display: grid; gap: .85rem; }
.profile-overview h2 { margin: 0; }
.profile-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; }
.profile-metric { display: grid; gap: .35rem; padding: .85rem; border: 1px solid var(--line); border-radius: .75rem; background: var(--base); overflow-wrap: anywhere; }
.profile-metric strong { font-size: 1.15rem; }
.profile-account-counts, .profile-nav { display: flex; flex-wrap: wrap; gap: .6rem 1rem; }
.profile-account-counts { font-size: .85rem; }
.profile-note { font-size: .85rem; margin: 0; }
.profile-edit-fields { display: grid; gap: .85rem; border: 0; margin: 0; padding: 0; min-width: 0; }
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
.library-review { display: grid; gap: .35rem; padding: .75rem; border: 1px solid var(--line); border-radius: .6rem; overflow-wrap: anywhere; }
.server-observation { margin: .55rem 0; font-size: .85rem; }
.server-observation summary { cursor: pointer; color: var(--quiet); }
.server-management { padding-top: .7rem; border-top: 1px solid var(--line); }
.server-management summary { cursor: pointer; color: var(--quiet); font-size: .86rem; }
.server-management .settings-form, .server-management > button { margin-top: .75rem; }
@media (max-width: 34rem) {
    .server-facts > div { grid-template-columns: 1fr; }
}

</style>
