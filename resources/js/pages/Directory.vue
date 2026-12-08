<script setup>
import { useForm, usePage, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, ChevronLeft, ChevronRight, Plus, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import DirectoryCard from '../components/admin/DirectoryCard.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, title: String, search: String,
    placeholder: String, stateLabel: String, records: Object, createUrl: String, createLabel: String, role: String,
    bulkUrl: String, exportUrl: String, memberGroups: Array, canManageGroups: Boolean, mailEnabled: Boolean, groupFilter: Number, accessFilter: String,
    requestFilter: String, showRequests: Boolean, filterServers: Array, serverFilter: Number, memberOverview: Object, lifecycle: String });
const page = usePage();
const term = ref(props.search);
const lifecycle = ref(props.lifecycle ?? '');
const overviewCards = computed(() => props.memberOverview ? [
    { key: '', label: 'Members', value: props.memberOverview.total, note: 'Non-admin accounts' },
    { key: 'enabled', label: 'Enabled', value: props.memberOverview.enabled, note: 'Not suspended or expired' },
    { key: 'expiring', label: 'Expiring soon', value: props.memberOverview.expiring, note: `Next ${props.memberOverview.expiryDays} days` },
    { key: 'expired', label: 'Expired', value: props.memberOverview.expired, note: 'Not suspended' },
    { key: 'disabled', label: 'Suspended', value: props.memberOverview.disabled, note: 'Disabled membership' },
    { key: 'without-active-server', label: 'No active server', value: props.memberOverview.withoutActiveServer, note: 'Enabled members needing access review' },
] : []);
const role = ref(props.role);
const groupFilter = ref(props.groupFilter ?? '');
const accessFilter = ref(props.accessFilter ?? '');
const requestFilter = ref(props.requestFilter ?? '');
const serverFilter = ref(props.serverFilter ?? '');
const requestStates = { off: 'Off', inactive: 'Access inactive', blocked: 'Needs setup', exhausted: 'Quota used', ready: 'Ready' };
const batchDialog = ref(null);
const selected = ref([]);
const selectable = computed(() => props.records.data.filter(record => !record.isAdmin).map(record => record.id));
const selectedMembers = computed(() => props.records.data.filter(record => selected.value.includes(record.id)));
const batch = useForm({ members: [], action: '', days: null, until: '', group: '', subject: '', body: '' });
const retry = useForm({});
const batchImpact = {
    disable: 'Suspends these members and their active accounts across their media servers.',
    enable: 'Restores access on their media servers if their Clubarr access has not expired.',
    extend: 'Adds days to each current end date, or to today if access already expired or has no end date.',
    'set-end': 'Applies this end date to every selected member.',
    'clear-end': 'Removes the access end date for each selected member.',
    remove: 'Deletes these member accounts and removes their access from every linked media server.',
    'add-group': 'Adds the selected members to the group and applies its rules.',
    'remove-group': 'Removes the selected members from the group.',
    message: 'Sends the message to the selected members.',
};
watch(() => props.lifecycle, value => { lifecycle.value = value ?? ''; });
watch(() => props.search, value => { term.value = value; });
watch(() => props.role, value => { role.value = value; });
watch(() => props.groupFilter, value => { groupFilter.value = value ?? ''; });
watch(() => props.accessFilter, value => { accessFilter.value = value ?? ''; });
watch(() => props.requestFilter, value => { requestFilter.value = value ?? ''; });
watch(() => props.serverFilter, value => { serverFilter.value = value ?? ''; });
watch(() => props.records.data.map(record => record.id).join(','), () => { selected.value = []; });

function search() {
    selected.value = [];
    router.get(props.urls[props.current], {
        search: term.value || undefined, role: role.value && role.value !== 'all' ? role.value : undefined,
        group_filter: groupFilter.value || undefined, access_filter: accessFilter.value || undefined,
        request_filter: requestFilter.value || undefined, server_filter: serverFilter.value || undefined,
        lifecycle: lifecycle.value || undefined,
    }, { preserveState: true, replace: true });
}

function chooseLifecycle(key) {
    lifecycle.value = key;
    if (role.value) role.value = 'members';
    accessFilter.value = '';
    search();
}

function changeRole() {
    if (role.value === 'admins') lifecycle.value = '';
    search();
}

function toggleMember(id, checked) {
    if (!selectable.value.includes(id)) return;
    selected.value = checked ? [...new Set([...selected.value, id])] : selected.value.filter(value => value !== id);
}

function openBatch() {
    batch.reset();
    batch.clearErrors();
    batchDialog.value.showModal();
}

function updateMembers() {
    if (batch.action === 'remove' && !window.confirm('Delete these Clubarr accounts and remove their access from every media server?')) return;
    batch.members = [...selected.value];
    batch.post(props.bulkUrl, {
        preserveScroll: true,
        onSuccess: () => { selected.value = []; batchDialog.value.close(); },
    });
}
</script>

<template>
    <AppShell :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><p class="eyebrow">Club management</p><h1>{{ title }}</h1></div>
            <div class="row-actions">
                <a v-if="exportUrl" class="button secondary" :href="exportUrl">Export CSV</a>
                <Link v-if="createUrl" class="button primary" :href="createUrl"><Plus :size="18" /> {{ createLabel }}</Link>
            </div>
        </header>
        <section v-if="memberOverview" aria-labelledby="member-overview-heading" class="member-overview">
            <div class="member-overview-heading">
                <div><p class="eyebrow">Membership lifecycle</p><h2 id="member-overview-heading">Member Control Center</h2></div>
                <span class="muted">All members · saved state</span>
            </div>
            <div class="member-overview-grid">
                <button v-for="card in overviewCards" :key="card.key" type="button" class="surface overview-card"
                    :aria-pressed="lifecycle === card.key && (!role || role === 'members')" @click="chooseLifecycle(card.key)">
                    <span>{{ card.label }}</span>
                    <strong>{{ card.value }}</strong>
                    <small class="muted">{{ card.note }}</small>
                </button>
            </div>
            <p class="muted overview-note">Expiring and no active server are subsets of enabled members. Counts exclude administrators and are independent of directory filters. Server access reflects saved accounts, not a live connection check.</p>
        </section>
        <p v-if="page.flash.notice" class="surface section batch-notice" role="status">{{ page.flash.notice }}</p>
        <section v-if="page.flash.memberBatchFailures" class="surface section" aria-labelledby="batch-failures">
            <h2 id="batch-failures">Media server changes needing a retry</h2>
            <ul class="lines">
                <li v-for="row in page.flash.memberBatchFailures.rows" :key="row.url">
                    <div><Link class="text-link" :href="row.url">{{ row.member }}</Link><p v-for="issue in row.issues" :key="issue">{{ issue }}</p></div>
                </li>
            </ul>
            <button type="button" class="button secondary" :disabled="retry.processing"
                @click="retry.transform(() => ({ retry: page.flash.memberBatchFailures.retry })).post(bulkUrl, { preserveScroll: true })">Retry failed members</button>
        </section>
        <section class="surface section">
            <form class="search inline" @submit.prevent="search">
                <label class="sr-only" for="search">{{ placeholder }}</label>
                <input id="search" v-model="term" type="search" :placeholder="placeholder">
                <label v-if="role" class="sr-only" for="directory-role">Account type</label>
                <select v-if="role" id="directory-role" v-model="role" @change="changeRole"><option value="all">All accounts</option><option value="members">Members only</option><option value="admins">Administrators only</option></select>
                <select v-if="memberGroups?.length" v-model="groupFilter" aria-label="Filter by group" @change="search">
                    <option value="">All groups</option><option v-for="group in memberGroups" :key="group.id" :value="group.id">{{ group.name }}</option>
                </select>
                <select v-if="memberGroups" v-model="accessFilter" aria-label="Filter by access" @change="lifecycle = ''; search()">
                    <option value="">All access states</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option>
                </select>
                <select v-if="filterServers?.length" v-model="serverFilter" aria-label="Filter by media server" @change="search">
                    <option value="">All media servers</option><option v-for="server in filterServers" :key="server.id" :value="server.id">{{ server.name }}</option>
                </select>
                <select v-if="showRequests" v-model="requestFilter" aria-label="Filter by request access" @change="search">
                    <option value="">All request states</option><option value="ready">Ready</option><option value="off">Off</option>
                    <option value="blocked">Needs setup or active access</option><option value="exhausted">Quota used</option>
                </select>
                <button class="button secondary"><Search :size="16" /> Search</button>
            </form>
            <div v-if="memberOverview && lifecycle" class="row-actions">
                <span class="pill">{{ overviewCards.find(card => card.key === lifecycle)?.label }}</span>
                <button class="text-link" type="button" @click="lifecycle = ''; search()">Clear lifecycle filter</button>
            </div>
            <div v-if="bulkUrl && selected.length" class="row-actions">
                <button class="button secondary" type="button" @click="openBatch">Actions for {{ selected.length }} selected</button>
                <button class="text-link" type="button" @click="selected = []">Clear selection</button>
            </div>
            <div v-if="records.data.length" class="table-wrap directory-table">
                <table>
                    <thead><tr>
                        <th v-if="bulkUrl"><input v-if="selectable.length" type="checkbox" aria-label="Select all members on this page" :checked="selected.length === selectable.length" :indeterminate="selected.length > 0 && selected.length < selectable.length" @change="selected = $event.target.checked ? [...selectable] : []"></th>
                        <th>Name</th><th>{{ stateLabel }}</th><th v-if="showRequests">Requests</th><th v-if="memberGroups" class="desktop-expiry">Access ends</th><th aria-label="Actions"></th>
                    </tr></thead>
                    <tbody><tr v-for="record in records.data" :key="record.id">
                        <td v-if="bulkUrl"><input v-if="!record.isAdmin" v-model="selected" type="checkbox" :value="record.id" :aria-label="`Select ${record.name}`"></td>
                        <td class="record-name"><strong>{{ record.name }}<span v-if="record.isSelf"> (you)</span></strong><small>{{ record.detail }}</small><small v-if="record.isAdmin">Administrator</small><small v-if="record.servers?.length">{{ record.servers.join(', ') }}</small><small v-if="record.groups?.length">{{ record.groups.join(', ') }}</small><small v-if="record.ends" class="mobile-expiry">Ends {{ record.ends }}</small></td>
                        <td><span class="pill" :class="{ good: record.good }">{{ record.state }}</span></td>
                        <td v-if="showRequests">
                            <Link class="text-link request-state" :href="record.manage + '#request-access'" :aria-label="`Request access for ${record.name}`">
                                <span class="pill" :class="{ good: record.requests.state === 'ready' }">{{ requestStates[record.requests.state] }}</span>
                                <small v-if="['ready', 'exhausted'].includes(record.requests.state)">{{ record.requests.limit === null ? 'Unlimited' : `${record.requests.remaining} of ${record.requests.limit} left` }}</small>
                            </Link>
                        </td>
                        <td v-if="memberGroups" class="desktop-expiry">{{ record.ends ?? 'No end date' }}</td>
                        <td><Link v-if="record.manage" class="text-link" :href="record.manage" :aria-label="`Manage ${record.name}`"><ArrowUpRight :size="18" /></Link></td>
                    </tr></tbody>
                </table>
            </div>
            <div v-if="records.data.length" class="directory-cards">
                <label v-if="bulkUrl && selectable.length" class="directory-select-all">
                    <input type="checkbox" :checked="selected.length === selectable.length" :indeterminate="selected.length > 0 && selected.length < selectable.length" @change="selected = $event.target.checked ? [...selectable] : []">
                    Select all members on this page
                </label>
                <DirectoryCard v-for="record in records.data" :key="record.id" :record="record" :state-label="stateLabel"
                    :show-requests="showRequests" :show-expiry="Boolean(memberGroups)" :bulk="Boolean(bulkUrl)"
                    :selected="selected.includes(record.id)" @toggle="toggleMember" />
            </div>
            <p v-if="!records.data.length" class="muted">No matching records.</p>
            <nav v-if="records.last_page > 1" class="pagination" aria-label="Directory pages">
                <Link v-if="records.prev_page_url" class="icon-button" :href="records.prev_page_url" aria-label="Previous page"><ChevronLeft :size="20" /></Link>
                <span>Page {{ records.current_page }} of {{ records.last_page }}</span>
                <Link v-if="records.next_page_url" class="icon-button" :href="records.next_page_url" aria-label="Next page"><ChevronRight :size="20" /></Link>
            </nav>
        </section>
        <dialog v-if="bulkUrl" ref="batchDialog" class="surface editor" aria-labelledby="member-batch-heading">
            <form class="settings-form" @submit.prevent="updateMembers">
                <h2 id="member-batch-heading">Update {{ selected.length }} selected members</h2>
                <label>Action
                    <select v-model="batch.action" aria-label="Action" required>
                        <option value="" disabled>Choose an action</option>
                        <option value="extend">Extend access by days</option><option value="set-end">Set access end date</option><option value="clear-end">Remove access end date</option>
                        <option value="enable">Enable access</option><option value="disable">Disable access</option>
                        <option v-if="canManageGroups && memberGroups?.length" value="add-group">Add to a group</option>
                        <option v-if="canManageGroups && memberGroups?.length" value="remove-group">Remove from a group</option>
                        <option v-if="mailEnabled" value="message">Send a message</option>
                        <option value="remove">Delete member accounts</option>
                    </select>
                </label>
                <label v-if="batch.action === 'extend'">Days to add<input v-model.number="batch.days" type="number" min="1" max="3650" required></label>
                <label v-if="batch.action === 'set-end'">Access ends<input v-model="batch.until" type="datetime-local" required></label>
                <label v-if="['add-group', 'remove-group'].includes(batch.action)">Group<select v-model="batch.group" required><option value="" disabled>Choose a group</option><option v-for="group in memberGroups" :key="group.id" :value="group.id">{{ group.name }}</option></select></label>
                <template v-if="batch.action === 'message'">
                    <label>Title<input v-model.trim="batch.subject" maxlength="120" required></label>
                    <label>Message<textarea v-model.trim="batch.body" maxlength="4000" rows="5" required></textarea></label>
                </template>
                <ul v-if="batch.hasErrors" class="errors" role="alert"><li v-for="(error, name) in batch.errors" :key="name">{{ error }}</li></ul>
                <section v-if="batch.action" class="batch-preview" aria-label="Affected members">
                    <h3>Affected members</h3>
                    <p class="muted">{{ batchImpact[batch.action] }}</p>
                    <ul class="lines">
                        <li v-for="member in selectedMembers" :key="member.id">
                            <strong>{{ member.name }}</strong>
                            <span class="muted">{{ member.servers?.join(', ') || 'No linked servers' }}</span>
                        </li>
                    </ul>
                </section>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="batchDialog.close()">Cancel</button><button class="button primary" :disabled="batch.processing">Apply action</button></div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.member-overview { display: grid; gap: .75rem; margin-bottom: 1.25rem; }
.member-overview-heading { display: flex; align-items: end; justify-content: space-between; flex-wrap: wrap; gap: .5rem; }
.member-overview-heading h2 { margin: 0; }
.member-overview-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 145px), 1fr)); gap: .75rem; }
.overview-card { display: grid; gap: .45rem; text-align: left; padding: 1rem; color: inherit; cursor: pointer; font: inherit; }
.overview-card strong { font-size: 1.8rem; font-variant-numeric: tabular-nums; line-height: 1; }
.overview-card[aria-pressed="true"] { outline: 2px solid currentColor; outline-offset: -2px; }
.overview-card:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }
.overview-note { margin: 0; font-size: .85rem; }
.batch-notice { white-space: pre-line; }
.batch-preview { overflow-wrap: anywhere; }
.request-state { display: grid; justify-items: start; gap: .2rem; }
.record-name { overflow-wrap: anywhere; }
.directory-cards { display: none; }
.directory-table table { min-width: 42rem; }
.directory-select-all { display: flex; align-items: center; gap: .6rem; padding: .5rem 0; }
.directory-select-all input { flex: none; width: 1.15rem; height: 1.15rem; }
.mobile-expiry { display: none; }
@media (max-width: 56rem) {
    .directory-table { display: none; }
    .directory-cards { display: grid; gap: .75rem; min-width: 0; }
}
@media (max-width: 40rem) {
    .desktop-expiry { display: none; }
    .mobile-expiry { display: block; }
}
</style>
