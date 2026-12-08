<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, RefreshCw, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import ServerLibraryCard from '../components/admin/ServerLibraryCard.vue';
import LibraryReferenceList from '../components/admin/LibraryReferenceList.vue';
import PortalPagination from '../components/PortalPagination.vue';
import { dateTime, number } from '../support/format.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, server: Object, counts: Object, invitationCounts: Object, records: Object, kinds: Array, kind: String, search: String, canChangeLibraries: Boolean, lastSync: String, syncDiagnostics: Object, selected: Object, issues: Object, links: Object });
const page = usePage();
const term = ref(props.search);
const type = ref(props.kind);
const busy = ref(false);
const sync = useForm({ action: 'sync-libraries', return_to: 'libraries' });
const stats = computed(() => [['Libraries', props.counts.libraries], ['All libraries', props.counts.all], ['Restricted accounts', props.counts.restricted], ['Unknown account scope', props.counts.unknown]]);
watch(() => [props.search, props.kind], ([search, kind]) => { term.value = search; type.value = kind; });
function filter() {
    router.get(props.links.self, { search: term.value || undefined, kind: type.value || undefined }, { replace: true, preserveState: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
}
function clear() { term.value = ''; type.value = ''; filter(); }
function synchronize() {
    if (!props.server.enabled || sync.processing || busy.value) return;
    if (!window.confirm('Refresh this server’s stored library catalogue? Missing libraries require confirmation from a later successful read. Existing account and invitation selections are not changed.')) return;
    sync.post(props.links.tools, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="server.name + ' · Libraries'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto ms-libraries-page">
            <Link :href="links.dashboard" class="text-link"><ArrowLeft :size="16" aria-hidden="true" /> Server dashboard</Link>
            <PageHeader eyebrow="Library manager" :title="server.name + ' · Libraries'" :description="server.provider + ' · Catalogue and stored access selections'">
                <button class="cx-btn is-primary" type="button" :disabled="!server.enabled || sync.processing || busy" @click="synchronize"><RefreshCw :size="16" aria-hidden="true" /> {{ sync.processing ? 'Synchronizing…' : 'Sync libraries only' }}</button>
            </PageHeader>
            <p class="cx-hint">Last recorded library sync: {{ lastSync ? dateTime(lastSync) : 'Not recorded yet' }}. Account scopes below include all stored statuses, not verified or currently enabled remote access.</p>
            <p v-if="syncDiagnostics?.state === 'held'" class="cx-notice is-warn" role="status">Removal held for safety: {{ syncDiagnostics.affected }} missing libraries. The previous catalogue is retained.</p>
            <p v-else-if="syncDiagnostics?.state === 'failed'" class="cx-notice is-fail" role="status">The last library sync failed. Review the server connection and retry.</p>
            <p v-else-if="syncDiagnostics?.state === 'running'" class="cx-hint">A library sync was started at {{ dateTime(syncDiagnostics.at) }}. Refresh to check the latest state.</p>
            <p v-if="!server.enabled" class="cx-notice is-warn">Server disabled. Library sync is unavailable.</p>
            <p v-if="page.flash.notice" class="cx-notice" role="status">{{ page.flash.notice }}</p>
            <p v-for="(error, field) in sync.errors" :key="field" class="errors" role="alert">{{ error }}</p>
            <div class="ms-library-metrics">
                <div v-for="item in stats" :key="item[0]" class="ms-library-metric"><span>{{ item[0] }}</span><strong>{{ number(item[1]) }}</strong></div>
            </div>
            <Panel title="Access scope" description="All-library selections include every currently stored library. Unknown scopes are never counted as all.">
                <p class="cx-hint">{{ canChangeLibraries ? 'The provider supports changing library selections through existing account management.' : 'The provider does not support changing active library permissions through Clubarr. Manage active permissions on the provider itself.' }}</p>
                <p v-if="invitationCounts" class="cx-hint">{{ number(invitationCounts.total) }} templates and outstanding invitations · {{ number(invitationCounts.all) }} all-library · {{ number(invitationCounts.restricted) }} restricted. These are stored references, not readiness or seat guarantees.</p>
                <p v-else class="cx-hint">Invitation scope details require invitation management permission.</p>
                <div class="cx-actions"><Link :href="links.users" class="cx-btn">Manage server accounts</Link><Link v-if="links.invitations" :href="links.invitations" class="cx-btn">Manage invitations</Link></div>
            </Panel>
            <Panel v-if="counts.accountMissing || invitationCounts?.missing" title="Selections needing review" description="Selected library IDs are absent from this stored catalogue. Do not automatically widen permissions.">
                <p class="cx-notice is-warn">{{ number(counts.accountMissing) }} account selections<template v-if="invitationCounts"> · {{ number(invitationCounts.missing) }} invitation or template selections</template> reference missing libraries.</p>
                <h3>Affected accounts</h3><LibraryReferenceList :rows="issues.accounts" type="account" />
                <template v-if="invitationCounts"><h3>Affected invitations and templates</h3><LibraryReferenceList :rows="issues.invitations" type="invitation" /></template>
                <p class="cx-hint">Up to 25 references of each type, subject to your permissions. Check the current catalogue and use the existing account or invitation editor to review each selection.</p>
            </Panel>
            <Panel v-if="selected" :title="selected.name + ' · References'" description="Preview of stored selections covering this library.">
                <template #footer><Link :href="links.self" class="cx-btn">Close reference preview</Link></template>
                <h3>{{ number(selected.accountScopes) }} stored account scopes</h3>
                <LibraryReferenceList :rows="selected.accounts" type="account" />
                <template v-if="selected.invitationScopes !== null"><h3>{{ number(selected.invitationScopes) }} invitation scopes</h3><LibraryReferenceList :rows="selected.invitations" type="invitation" /></template>
                <p class="cx-hint">First 25 matching references of each type, subject to role restrictions. Unknown scopes are excluded. Review existing member or invitation details to make changes.</p>
            </Panel>
            <Panel title="Library catalogue" :description="number(records.total) + ' matching libraries'">
                <form class="cx-actions ms-library-filters" @submit.prevent="filter">
                    <label class="cx-field">Search libraries<input v-model="term" type="search" maxlength="100" placeholder="Library name"></label>
                    <label class="cx-field">Library type<select v-model="type" @change="filter"><option value="">All types</option><option v-for="value in kinds" :key="value" :value="value">{{ value }}</option></select></label>
                    <button class="cx-btn" :disabled="busy"><Search :size="16" aria-hidden="true" /> Search</button><button v-if="search || kind" type="button" class="cx-btn" :disabled="busy" @click="clear">Clear</button>
                </form>
                <EmptyState v-if="!records.data.length" title="No matching libraries" text="Change the filters or synchronize the server catalogue." />
                <div v-else class="ms-library-grid"><ServerLibraryCard v-for="library in records.data" :key="library.id" :library="library" /></div>
                <PortalPagination :records="records" label="Library pages" />
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped>
.ms-libraries-page { display: grid; gap: 1rem; min-width: 0; }
.ms-library-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; margin: .85rem 0; }
.ms-library-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: .65rem; }
.ms-library-metric { display: grid; gap: .25rem; padding: .9rem; border: 1px solid var(--cx-line); border-radius: .7rem; min-width: 0; }
.ms-library-metric span { color: var(--cx-muted); font-size: .8rem; }
.ms-library-metric strong { font-size: 1.6rem; }
.ms-library-filters { align-items: flex-end; }
.ms-library-filters .cx-field { flex: 1 1 10rem; }
@media (max-width: 600px) { .ms-library-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); } .ms-library-metric { padding: .7rem; } .ms-library-filters .cx-field { flex: 1 1 100%; } }
</style>
