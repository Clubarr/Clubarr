<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import { dateTime } from '../support/format.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, servers: Array, selectedServer: Number, canLink: Boolean });
const page = usePage();
const selected = ref(props.selectedServer || props.servers.find(s => s.enabled)?.id || '');
const server = computed(() => props.servers.find(s => s.id === Number(selected.value)));
const snapshots = ref({});
const rows = ref(null);
const loading = ref(false);
const error = ref('');
const search = ref('');
const filter = ref('review');
const offset = ref(0);
const review = ref(null);
const memberSearch = ref('');
const members = ref([]);
const memberLoading = ref(false);
const form = useForm({ action: '', remote: '', member: null });
let scanAbort, memberAbort;
const display = computed(() => (rows.value ?? []).filter(u => (filter.value === 'all' || u.ignored === (filter.value === 'ignored')) && [u.name, u.email].some(v => String(v ?? '').toLowerCase().includes(search.value.trim().toLowerCase()))));
const visible = computed(() => display.value.slice(offset.value, offset.value + 25));
const summary = s => snapshots.value[s.id] ?? s;
const total = computed(() => props.servers.filter(s => s.enabled).reduce((n, s) => n + (Number(summary(s).count) || 0), 0));
function reset() {
    scanAbort?.abort(); memberAbort?.abort(); rows.value = null; loading.value = false; memberLoading.value = false;
    error.value = ''; review.value = null; search.value = ''; offset.value = 0; form.clearErrors(); members.value = [];
}
async function scan() {
    if (!server.value?.enabled || loading.value || form.processing) return;
    const target = server.value;
    reset(); scanAbort = new AbortController(); const signal = scanAbort.signal; loading.value = true;
    try {
        const response = await fetch(target.scanUrl, { headers: { Accept: 'application/json' }, cache: 'no-store', signal });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !Array.isArray(data.users)) throw new Error(data.message || 'Scan failed.');
        if (!signal.aborted) { rows.value = data.users; snapshots.value = { ...snapshots.value, [target.id]: { count: data.count, observedAt: data.observedAt } }; }
    } catch (e) { if (!signal.aborted) error.value = e.message; }
    finally { if (!signal.aborted) loading.value = false; }
}
function selectServer(id) { if (form.processing) return; selected.value = id; reset(); }
function choose(action, row) {
    if (form.processing || loading.value) return;
    memberAbort?.abort(); memberLoading.value = false;
    review.value = { action, row, serverId: server.value.id }; form.clearErrors(); form.member = null; members.value = []; memberSearch.value = '';
}
async function findMembers() {
    if (!review.value || review.value.action !== 'link' || !memberSearch.value.trim() || memberLoading.value) return;
    memberAbort?.abort(); memberAbort = new AbortController(); const signal = memberAbort.signal; memberLoading.value = true; members.value = []; form.member = null;
    try {
        const response = await fetch(server.value.membersUrl + '?search=' + encodeURIComponent(memberSearch.value.trim()), { headers: { Accept: 'application/json' }, cache: 'no-store', signal });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !Array.isArray(data.members)) throw new Error('Member search failed.');
        if (!signal.aborted) members.value = data.members;
    } catch (e) { if (!signal.aborted) form.setError('member', e.message); }
    finally { if (!signal.aborted) memberLoading.value = false; }
}
function submit() {
    if (!review.value || form.processing || review.value.serverId !== server.value?.id || (review.value.action === 'link' && !form.member)) return;
    form.action = review.value.action; form.remote = review.value.row.id;
    form.post(server.value.actionUrl, { preserveScroll: true, preserveState: true, onSuccess: () => { snapshots.value = {}; reset(); } });
}
onBeforeUnmount(() => { scanAbort?.abort(); memberAbort?.abort(); });
</script>

<template>
    <AppShell title="Unmanaged users" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto unmanaged">
            <PageHeader eyebrow="Server management" title="Unmanaged users" description="Review existing media accounts without creating a second server user. Nothing is deleted from a media server.">
                <Link :href="urls.servers" class="cx-btn">Media servers</Link>
            </PageHeader>
            <p class="cx-hint">{{ total }} accounts to review across enabled servers, based on stored observations. Unknown or older counts may be incomplete. Scan a server to verify.</p>
            <div class="unmanaged-servers">
                <button v-for="s in servers" :key="s.id" type="button" class="cx-panel unmanaged-server" :class="{ 'is-selected': server?.id === s.id }" :aria-pressed="server?.id === s.id" :disabled="form.processing" @click="selectServer(s.id)">
                    <strong>{{ s.name }}</strong><span>{{ s.provider }} · {{ s.enabled ? 'Enabled' : 'Disabled' }}</span>
                    <strong class="cx-stat-value">{{ summary(s).count ?? '—' }}</strong><span>To review · {{ summary(s).observedAt ? dateTime(summary(s).observedAt) : 'Observation time unknown' }}</span>
                </button>
            </div>
            <p v-if="page.flash.notice" role="status" class="cx-notice">{{ page.flash.notice }}</p>
            <Panel v-if="page.flash.imports?.length" title="Import results" description="Share personal claim links privately with their intended users. Links are shown once.">
                <div v-for="row in page.flash.imports" :key="row.username"><strong>{{ row.username }}</strong> · {{ ({ link: 'Personal claim link created', mailed: 'Password setup sent', linked: 'Linked', failed: 'Failed' })[row.result] || row.result }}<label v-if="row.link" class="cx-field">Personal link<input readonly :value="row.link" @focus="$event.target.select()"></label></div>
            </Panel>
            <Panel v-if="server" :title="server.name + ' · Remote accounts'">
                <template #actions><Link :href="server.usersUrl" class="cx-btn">All server users</Link><button class="cx-btn is-primary" :disabled="!server.enabled || loading || form.processing" @click="scan">{{ loading ? 'Scanning…' : 'Scan server users' }}</button></template>
                <p v-if="!server.enabled" class="cx-hint">Enable the server before scanning.</p>
                <p v-if="error" class="errors" role="alert">{{ error }}</p>
                <p v-if="rows === null && !loading && !error" class="cx-hint">Scan this server to see the current list. Administrator and linked accounts are excluded.</p>
                <template v-if="rows !== null">
                    <div class="cx-actions"><label class="cx-field">Search users<input v-model="search" type="search" maxlength="100" @input="offset = 0"></label><label class="cx-field">Show<select v-model="filter" @change="offset = 0"><option value="review">Needs review</option><option value="ignored">Ignored</option><option value="all">All accounts</option></select></label></div>
                    <p class="cx-hint">{{ display.length }} matching · {{ rows.filter(u => u.ignored).length }} ignored</p>
                    <div v-for="row in visible" :key="row.id" class="unmanaged-row">
                        <div><strong>{{ row.name }}</strong><small v-if="row.email">{{ row.email }}</small><small>{{ row.ignored ? 'Ignored' : row.disabled ? 'Remote disabled' : 'Not linked' }}</small></div>
                        <div class="cx-actions">
                            <button v-if="row.ignored" class="cx-btn" :disabled="form.processing" @click="choose('restore', row)">Restore to review</button>
                            <template v-else><button class="cx-btn is-primary" :disabled="form.processing" @click="choose('import', row)">Invite to Clubarr</button><button v-if="canLink" class="cx-btn" :disabled="form.processing" @click="choose('link', row)">Link member</button><button class="cx-btn" :disabled="form.processing" @click="choose('ignore', row)">Ignore</button></template>
                        </div>
                    </div>
                    <p v-if="!display.length" class="cx-hint">No matching accounts.</p>
                    <div v-if="display.length > 25" class="cx-actions"><button class="cx-btn" :disabled="offset === 0" @click="offset -= 25">Previous</button><span>{{ offset + 1 }}–{{ Math.min(offset + 25, display.length) }}</span><button class="cx-btn" :disabled="offset + 25 >= display.length" @click="offset += 25">Next</button></div>
                </template>
                <div v-if="review" class="unmanaged-review">
                    <h3>{{ ({ import: 'Invite to Clubarr', link: 'Link existing member', ignore: 'Ignore account', restore: 'Restore to review' })[review.action] }} · {{ review.row.name }}</h3>
                    <p class="cx-hint">{{ review.action === 'import' ? (review.row.method === 'email' ? 'Use the provider email to match a member or send password setup.' : 'Create a personal claim link to share with this user.') : 'This does not change remote library access or delete an account.' }}</p>
                    <form v-if="review.action === 'link'" class="cx-actions" @submit.prevent="findMembers"><label class="cx-field">Find member<input v-model="memberSearch" maxlength="100" type="search" @input="members = []; form.member = null; memberAbort?.abort(); memberLoading = false"></label><button class="cx-btn" :disabled="memberLoading || form.processing">Search</button></form>
                    <label v-if="members.length" class="cx-field">Choose member<select v-model="form.member"><option :value="null">Select member</option><option v-for="m in members" :key="m.id" :value="m.id">{{ m.name }} · {{ m.email }}</option></select></label>
                    <p v-for="(message, key) in form.errors" :key="key" class="errors" role="alert">{{ message }}</p>
                    <div class="cx-actions"><button class="cx-btn" :disabled="form.processing" @click="review = null">Cancel</button><button class="cx-btn is-primary" :disabled="form.processing || (review.action === 'link' && !form.member)" @click="submit">Confirm</button></div>
                </div>
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped>
.unmanaged { display: grid; gap: 1rem; min-width: 0; }
.unmanaged-servers { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .6rem; }
.unmanaged-server { display: grid; gap: .35rem; padding: 1rem; color: inherit; text-align: left; cursor: pointer; font: inherit; overflow-wrap: anywhere; }
.unmanaged-server.is-selected { outline: 2px solid var(--cx-accent-ink); outline-offset: -2px; }
.unmanaged-server span, .unmanaged-row small { color: var(--cx-muted); font-size: .8rem; }
.unmanaged-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: .6rem; border-bottom: 1px solid var(--cx-line); padding: .8rem 0; overflow-wrap: anywhere; }
.unmanaged-row > div:first-child, .unmanaged-review { display: grid; gap: .4rem; }
.unmanaged-review { padding: .9rem; border: 1px solid var(--cx-line); border-radius: .6rem; margin-top: .8rem; }
@media (max-width: 680px) { .unmanaged-row { grid-template-columns: minmax(0, 1fr); } .unmanaged-servers { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
