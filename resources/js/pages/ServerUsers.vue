<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, RefreshCw, Search, UserPlus, Users } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import ServerLinkedUsers from '../components/admin/ServerLinkedUsers.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { number } from '../support/format.js';
import { importableSelection, matchingRemoteUsers, toggleRemoteUser } from '../support/serverUsers.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, server: Object, counts: Object, records: Object, search: String, status: String, links: Object });
const page = usePage();
const term = ref(props.search);
const state = ref(props.status);
const busy = ref(false);
const tab = ref('linked');
const remote = ref(null);
const remoteSearch = ref('');
const remotePage = ref(1);
const selected = ref([]);
const scanError = ref('');
const scanning = ref(false);
const review = ref(false);
let abort;
const form = useForm({ action: 'import', remote: [], return_to: 'users' });
const matching = computed(() => matchingRemoteUsers(remote.value ?? [], remoteSearch.value));
const lastPage = computed(() => Math.max(1, Math.ceil(matching.value.length / 25)));
const displayed = computed(() => matching.value.slice((remotePage.value - 1) * 25, remotePage.value * 25));
const selection = computed(() => importableSelection(selected.value, remote.value ?? []));
const reviewed = computed(() => (remote.value ?? []).filter(row => selection.value.includes(row.id)));
const occupied = computed(() => props.counts.active + props.counts.pending + props.counts.held);
watch(remoteSearch, () => { remotePage.value = 1; });
watch(() => [props.search, props.status], ([search, status]) => { term.value = search; state.value = status; });
function filter() {
    router.get(props.links.self, { search: term.value || undefined, status: state.value || undefined }, { preserveState: true, replace: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
}
function clear() { term.value = ''; state.value = ''; filter(); }
function toggle(id) { selected.value = toggleRemoteUser(selected.value, id); review.value = false; }
async function scan() {
    if (!props.server.enabled || scanning.value || form.processing) return;
    abort?.abort();
    abort = new AbortController();
    const signal = abort.signal;
    scanning.value = true;
    scanError.value = '';
    remote.value = null;
    selected.value = [];
    review.value = false;
    remoteSearch.value = '';
    remotePage.value = 1;
    form.clearErrors();
    try {
        const response = await fetch(props.links.scan, { headers: { Accept: 'application/json' }, cache: 'no-store', signal });
        const result = await response.json().catch(() => ({}));
        if (!response.ok || !Array.isArray(result.users)) throw new Error(result.message || 'The server user list could not be loaded.');
        if (!signal.aborted) remote.value = result.users;
    } catch (error) {
        if (!signal.aborted) scanError.value = error.message;
    } finally {
        if (!signal.aborted) scanning.value = false;
    }
}
onBeforeUnmount(() => abort?.abort());
function submit() {
    if (!props.server.enabled || !review.value || !selection.value.length || form.processing || scanning.value) return;
    form.remote = selection.value;
    form.post(props.links.tools, { preserveScroll: true, preserveState: true, onSuccess: () => { remote.value = null; selected.value = []; review.value = false; form.reset('remote'); }, onError: () => { review.value = false; } });
}
</script>

<template>
    <AppShell :title="server.name + ' · Users'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto ms-users-page">
            <Link :href="links.dashboard" class="text-link"><ArrowLeft :size="16" aria-hidden="true" /> Server dashboard</Link>
            <PageHeader eyebrow="Server user management" :title="server.name + ' · Users'" :description="server.provider + ' · Manage existing access and import users'">
                <Link :href="links.settings" class="cx-btn"><RefreshCw :size="16" aria-hidden="true" /> Existing server tools</Link>
            </PageHeader>
            <div v-if="!server.enabled" class="cx-notice is-warn">This server is disabled. Stored account states do not mean members currently have access.</div>
            <div class="cx-stats ms-users-stats">
                <div v-for="item in [['Active accounts', counts.active], ['Pending activation', counts.pending], ['Disabled accounts', counts.disabled], ['Reserved seats', counts.held]]" :key="item[0]" class="cx-stat"><span class="cx-stat-label">{{ item[0] }}</span><strong class="cx-stat-value">{{ number(item[1]) }}</strong></div>
            </div>
            <p class="cx-hint">Occupied seats: {{ number(occupied) }} / {{ server.capacity === null ? 'Unlimited' : number(server.capacity) }}. Importing existing users is not an invitation and does not change remote library permissions.</p>
            <div class="cx-actions ms-users-tabs" role="group" aria-label="Server user views">
                <button type="button" class="cx-btn" :class="{ 'is-primary': tab === 'linked' }" :aria-pressed="tab === 'linked'" @click="tab = 'linked'"><Users :size="16" aria-hidden="true" /> Linked accounts</button>
                <button type="button" class="cx-btn" :class="{ 'is-primary': tab === 'import' }" :aria-pressed="tab === 'import'" @click="tab = 'import'"><UserPlus :size="16" aria-hidden="true" /> Import existing users</button>
            </div>
            <p v-if="page.flash.notice" role="status" class="cx-notice">{{ page.flash.notice }}</p>
            <Panel v-if="page.flash.imports?.length" title="Import results" description="Personal claim links are shown once. Copy them now and share them privately with the intended user.">
                <div class="ms-import-results">
                    <div v-for="(row, index) in page.flash.imports" :key="index" class="ms-remote-row">
                        <div class="ms-remote-identity"><strong>{{ row.username }}</strong><StatusBadge :status="row.result === 'failed' ? 'fail' : 'ok'" :label="({ link: 'Personal link created', mailed: 'Password setup sent', linked: 'Linked', failed: 'Failed' })[row.result] || row.result" />
                            <label v-if="row.link" class="cx-field">Personal claim link<input :value="row.link" readonly @focus="$event.target.select()"></label></div>
                    </div>
                </div>
            </Panel>
            <Panel v-if="tab === 'linked'" title="Linked server accounts" description="Stored account status, not a live check.">
                <form v-if="records" class="cx-actions ms-users-filters" @submit.prevent="filter">
                    <label class="cx-field">Search accounts<input v-model="term" type="search" placeholder="Username or member" maxlength="100"></label>
                    <label class="cx-field">Status<select v-model="state" @change="filter"><option value="">All statuses</option><option value="active">Active</option><option value="pending">Pending</option><option value="disabled">Disabled</option></select></label>
                    <button class="cx-btn" :disabled="busy"><Search :size="16" aria-hidden="true" /> Search</button>
                    <button v-if="search || status" type="button" class="cx-btn" :disabled="busy" @click="clear">Clear</button>
                </form>
                <p v-if="records" class="cx-hint" role="status">{{ records.total }} matching accounts visible to your role. Totals above include all stored accounts.</p>
                <ServerLinkedUsers :records="records" />
            </Panel>
            <Panel v-else title="Import existing users" description="Scan only this media server. Server administrators and already linked users are excluded.">
                <div class="cx-actions"><button type="button" class="cx-btn is-primary" :disabled="!server.enabled || scanning || form.processing" @click="scan"><RefreshCw :size="16" aria-hidden="true" /> {{ scanning ? 'Scanning…' : 'Scan server users' }}</button></div>
                <p v-if="scanError" class="errors" role="alert">{{ scanError }} Try scanning again.</p>
                <p v-if="scanning" class="cx-hint" role="status">Reading the remote user list…</p>
                <EmptyState v-if="!scanning && !scanError && remote === null" title="Scan required" text="Nothing is imported or changed until you review and confirm selected users." />
                <EmptyState v-else-if="remote && !remote.length" title="No unlinked users found" text="The server returned no eligible remote accounts." />
                <template v-if="remote?.length">
                    <div class="cx-actions ms-users-filters"><label class="cx-field">Search remote users<input v-model="remoteSearch" type="search" placeholder="Username or email" :disabled="form.processing"></label><p class="cx-hint" role="status">{{ matching.length }} matching · {{ selection.length }} selected (maximum 100)</p></div>
                    <div class="ms-remote-list">
                        <label v-for="row in displayed" :key="row.id" class="ms-remote-row">
                            <input type="checkbox" :checked="selected.includes(row.id)" :disabled="form.processing || (!selected.includes(row.id) && selected.length >= 100)" @change="toggle(row.id)">
                            <span class="ms-remote-identity"><strong>{{ row.name }}</strong><span v-if="row.email">{{ row.email }}</span><span>{{ row.method === 'email' ? 'Email match or password setup' : 'Personal claim link' }}</span></span>
                            <StatusBadge :status="row.disabled ? 'off' : 'info'" :label="row.disabled ? 'Remote disabled' : 'Unlinked'" />
                        </label>
                        <EmptyState v-if="!displayed.length" title="No matching remote users" text="Change the search to find another account." />
                    </div>
                    <div v-if="lastPage > 1" class="cx-actions"><button class="cx-btn" type="button" :disabled="remotePage === 1" @click="remotePage--">Previous</button><span>Page {{ remotePage }} of {{ lastPage }}</span><button class="cx-btn" type="button" :disabled="remotePage === lastPage" @click="remotePage++">Next</button></div>
                    <div class="cx-actions"><button class="cx-btn" type="button" :disabled="!selection.length || form.processing" @click="selected = []; review = false">Clear selection</button><button class="cx-btn is-primary" type="button" :disabled="!selection.length || form.processing" @click="review = true">Review {{ selection.length }} selected</button></div>
                    <div v-if="review" class="ms-review-import">
                        <h3>Confirm import · {{ reviewed.length }} users</h3>
                        <p class="cx-hint">Clubarr rechecks that every selected account is still unlinked. Known email addresses may match existing members or create password setup emails; users without an email get a personal claim link. Administrator accounts will not be linked automatically.</p>
                        <ul><li v-for="row in reviewed" :key="row.id">{{ row.name }} · {{ row.method === 'email' ? 'Email workflow' : 'Claim link' }}</li></ul>
                        <div class="cx-actions"><button type="button" class="cx-btn" :disabled="form.processing" @click="review = false">Back</button><button type="button" class="cx-btn is-primary" :disabled="!server.enabled || form.processing || !selection.length" @click="submit">{{ form.processing ? 'Importing…' : 'Confirm import' }}</button></div>
                    </div>
                </template>
                <p v-for="(error, field) in form.errors" :key="field" class="errors" role="alert">{{ error }}</p>
                <template #footer><p class="cx-hint">For access changes, open a linked account. Existing server tools retain synchronization and separately confirmed remote deletion.</p></template>
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped>
.ms-users-page { display: grid; gap: 1rem; min-width: 0; }
.ms-users-tabs { border-bottom: 1px solid var(--cx-line); padding-bottom: .65rem; }
.ms-users-filters { align-items: flex-end; margin-bottom: .85rem; }
.ms-users-filters .cx-field { flex: 1 1 10rem; }
.ms-remote-list, .ms-import-results { display: grid; gap: .5rem; margin: .85rem 0; }
.ms-remote-row { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; border: 1px solid var(--cx-line); border-radius: .6rem; padding: .75rem; min-width: 0; }
.ms-remote-identity { flex: 1 1 10rem; display: grid; gap: .2rem; min-width: 0; overflow-wrap: anywhere; }
.ms-remote-identity > span:not(.cx-status) { color: var(--cx-muted); font-size: .8rem; }
.ms-remote-identity input { min-width: 0; }
.ms-review-import { display: grid; gap: .6rem; border: 1px solid var(--cx-line); border-radius: .65rem; padding: .85rem; margin-top: 1rem; }
.ms-review-import ul { max-height: 14rem; overflow: auto; overflow-wrap: anywhere; margin: 0; }
@media (max-width: 600px) { .ms-users-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; } .ms-users-stats .cx-stat { padding: .65rem; } .ms-users-filters .cx-field { flex: 1 1 100%; } .ms-users-tabs .cx-btn { flex: 1 1 8rem; } }
</style>
