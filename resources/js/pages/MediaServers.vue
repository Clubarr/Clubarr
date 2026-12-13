<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { Activity, CircleAlert, Plus, RefreshCw, Search, Server, Users } from '../../theme/icons.js';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import MediaServerCard from '../components/admin/MediaServerCard.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import PortalPagination from '../components/PortalPagination.vue';
import { dateTime, number } from '../support/format.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, records: Object,
    search: String, status: String, type: String, types: Object, totals: Object,
    canViewLive: Boolean, collectedAt: String, createUrl: String,
});
const page = usePage();
const term = ref(props.search);
const state = ref(props.status);
const provider = ref(props.type);
const busy = ref(false);
const filters = [['all', 'All statuses'], ['online', 'Online'], ['attention', 'Needs attention'], ['stale', 'Stale'], ['unchecked', 'Awaiting check'], ['disabled', 'Disabled']];
const filtered = computed(() => !!props.search || props.status !== 'all' || !!props.type);
watch(() => [props.search, props.status, props.type], ([search, status, type]) => { term.value = search; state.value = status; provider.value = type; });
function apply() {
    router.get(props.urls.servers, {
        search: term.value || undefined, status: state.value === 'all' ? undefined : state.value, type: provider.value || undefined,
    }, { preserveState: true, replace: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
}
function clear() { term.value = ''; state.value = 'all'; provider.value = ''; apply(); }
function refresh() { router.reload({ only: ['records', 'totals', 'collectedAt'], onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } }); }
</script>

<template>
    <AppShell title="Media servers" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto ms-overview">
            <PageHeader eyebrow="Server management" title="Media servers" description="Monitor server connections, account capacity and available playback activity from one place.">
                <button type="button" class="cx-btn" :disabled="busy" @click="refresh"><RefreshCw data-icon-role="action" aria-hidden="true" /> Refresh overview</button>
                <Link v-if="urls.unmanagedUsers" :href="urls.unmanagedUsers" class="cx-btn"><Users data-icon-role="action" aria-hidden="true" /> Unmanaged users</Link>
                <Link :href="createUrl" class="cx-btn is-primary"><Plus data-icon-role="feedback" aria-hidden="true" /> Add server</Link>
            </PageHeader>
            <p v-if="page.flash.notice" role="status" class="cx-notice">{{ page.flash.notice }}</p>
            <div class="cx-stats ms-stats">
                <div class="cx-stat"><span class="cx-stat-label"><Server data-icon-role="action" aria-hidden="true" /> Servers</span><strong class="cx-stat-value">{{ number(totals.servers) }}</strong><span class="cx-stat-detail">{{ number(totals.enabledServers) }} enabled</span></div>
                <div class="cx-stat"><span class="cx-stat-label"><Activity data-icon-role="action" aria-hidden="true" /> Online</span><strong class="cx-stat-value">{{ number(totals.online) }} / {{ number(totals.servers) }}</strong><span class="cx-stat-detail">Checked within 15 min</span></div>
                <div class="cx-stat" :class="{ 'is-warn': totals.attention + totals.stale > 0 }"><span class="cx-stat-label"><CircleAlert data-icon-role="action" aria-hidden="true" /> Needs review</span><strong class="cx-stat-value">{{ number(totals.attention + totals.stale + totals.unchecked) }}</strong><span class="cx-stat-detail">{{ totals.attention }} failing · {{ totals.stale }} stale · {{ totals.unchecked }} unchecked</span></div>
                <div class="cx-stat"><span class="cx-stat-label"><Users data-icon-role="action" aria-hidden="true" /> Server accounts</span><strong class="cx-stat-value">{{ number(totals.accounts) }}</strong><span class="cx-stat-detail">All states; not unique members</span></div>
                <div v-if="canViewLive" class="cx-stat"><span class="cx-stat-label"><Activity data-icon-role="action" aria-hidden="true" /> Observed streams</span><strong class="cx-stat-value">{{ number(totals.streams) }}</strong><span class="cx-stat-detail">{{ totals.measuredServers }} of {{ totals.enabledServers }} enabled servers measured</span></div>
            </div>
            <div class="ms-toolbar">
                <form class="cx-actions ms-filters" @submit.prevent="apply">
                    <label class="cx-field">Search servers<input v-model="term" type="search" placeholder="Server name" maxlength="100"></label>
                    <label class="cx-field">Provider<select v-model="provider" @change="apply"><option value="">All providers</option><option v-for="(label, value) in types" :key="value" :value="value">{{ label }}</option></select></label>
                    <label class="cx-field">Status<select v-model="state" @change="apply"><option v-for="item in filters" :key="item[0]" :value="item[0]">{{ item[1] }}</option></select></label>
                    <button class="cx-btn" :disabled="busy"><Search data-icon-role="action" aria-hidden="true" /> Search</button>
                    <button v-if="filtered" type="button" class="cx-btn is-ghost" :disabled="busy" @click="clear">Clear filters</button>
                </form>
                <div class="cx-actions ms-secondary-links">
                    <Link v-if="urls.analyticsServers" :href="urls.analyticsServers" class="cx-btn">Server health</Link>
                    <Link v-if="urls.live" :href="urls.live" class="cx-btn">Live activity</Link>
                </div>
            </div>
            <p class="cx-hint ms-result" role="status">{{ records.total }} matching servers · stored observations, not live connection tests<span v-if="canViewLive && collectedAt"> · Playback sampled {{ dateTime(collectedAt) }}</span></p>
            <div v-if="records.data.length" class="cx-grid ms-cards">
                <MediaServerCard v-for="server in records.data" :key="server.id" :server="server" />
            </div>
            <EmptyState v-else :icon="Server" :title="filtered ? 'No matching servers' : 'No media servers yet'" :text="filtered ? 'Change or clear the filters to find another server.' : 'Connect Plex, Jellyfin, Emby or Silo to start managing access.'">
                <button v-if="filtered" type="button" class="cx-btn" @click="clear">Clear filters</button>
                <Link v-else :href="createUrl" class="cx-btn is-primary">Add server</Link>
            </EmptyState>
            <PortalPagination :records="records" label="Media server pages" />
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/MediaServers.css"></style>
