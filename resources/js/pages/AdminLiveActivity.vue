<script setup>
import { Activity, AudioLines, CircleAlert, Cpu, Gauge, MonitorPlay, Pause, Play, Radio, RefreshCw, Users } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Meter from '../components/admin/Meter.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Kpi from '../components/analytics/Kpi.vue';
import Poster from '../components/analytics/Poster.vue';
import { bandwidth, clock, decisionLabel, decisionTone, progress, resolutionLabel } from '../support/analytics.js';
import { number, relative } from '../support/format.js';
import { currentPicture, knownDecision, liveTotals, matchesStream, viewerKey } from '../support/liveActivity.js';
import { locale, mark, t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, activity: Object, interval: Number, period: Object, ranges: Array, initialServer: { type: String, default: '' } });

const data = ref(props.activity);
const failed = ref(false);
const loading = ref(false);
const paused = ref(false);
const now = ref(Date.now());
const seconds = Math.max(15, Number(props.interval) || 30);
let timer;
let ticker;
let controller;
let disposed = false;

async function refresh() {
    if (disposed || document.hidden || !props.urls?.liveData) return;
    clearTimeout(timer);
    controller?.abort();
    const request = new AbortController();
    controller = request;
    loading.value = true;
    let timedOut = false;
    const deadline = setTimeout(() => { timedOut = true; request.abort(); }, 15000);
    try {
        const response = await fetch(props.urls.liveData, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: request.signal });
        if (disposed || request.signal.aborted || controller !== request) return;
        if ([401, 403, 419].includes(response.status)) data.value = { at: null, servers: [], sessions: [] };
        if (!response.ok) throw new Error(String(response.status));
        const result = await response.json();
        if (!Array.isArray(result.servers) || !Array.isArray(result.sessions)) throw new Error('Invalid snapshot');
        if (disposed || request.signal.aborted || controller !== request) return;
        data.value = result;
        now.value = Date.now();
        failed.value = false;
    } catch (error) {
        if (!disposed && (!request.signal.aborted || timedOut) && controller === request) failed.value = true;
    } finally {
        clearTimeout(deadline);
        if (!disposed && controller === request) {
            loading.value = false;
            if (!document.hidden && !paused.value && (!request.signal.aborted || timedOut)) timer = setTimeout(refresh, seconds * 1000);
        }
    }
}
function visibility() {
    now.value = Date.now();
    if (document.hidden) { clearTimeout(timer); controller?.abort(); } else if (!paused.value) refresh();
}
function togglePause() {
    paused.value = !paused.value;
    if (paused.value) { clearTimeout(timer); controller?.abort(); } else refresh();
}
onMounted(() => {
    if (props.urls?.liveData && !document.hidden) timer = setTimeout(refresh, seconds * 1000);
    ticker = setInterval(() => { now.value = Date.now(); }, 10000);
    document.addEventListener('visibilitychange', visibility);
});
onBeforeUnmount(() => {
    disposed = true;
    clearTimeout(timer);
    clearInterval(ticker);
    controller?.abort();
    document.removeEventListener('visibilitychange', visibility);
});

const emptyFilters = () => ({ user: '', decision: '', client: '', state: '', search: '', currentOnly: false });
const scope = ref({ server: props.initialServer, integration: '' });
const filters = ref(emptyFilters());
const picture = computed(() => currentPicture(data.value, now.value, seconds, failed.value));
const servers = computed(() => picture.value.servers);
const scopedServers = computed(() => servers.value.filter(s => (!scope.value.server || String(s.id) === scope.value.server) && (!scope.value.integration || s.type === scope.value.integration)));
const scopeIds = computed(() => new Set(scopedServers.value.map(s => s.id)));
const sessions = computed(() => picture.value.sessions.filter(s => scopeIds.value.has(s.serverId)));
const who = s => s.member ?? s.username ?? t('Unknown user');
const options = key => [...new Set(sessions.value.map(s => key(s)).filter(Boolean))].sort((a, b) => String(a).localeCompare(String(b)));
const viewers = computed(() => [...new Map(sessions.value.filter(s => viewerKey(s)).map(s => [viewerKey(s), who(s) + (s.memberId == null ? ' · ' + s.server : '')])).entries()].sort((a,b) => a[1].localeCompare(b[1])));
const shown = computed(() => sessions.value.filter(s => matchesStream(s, filters.value)).sort((a,b) => Number(a.stale) - Number(b.stale)));
const totals = computed(() => liveTotals(scopedServers.value, sessions.value));
const value = n => n === null ? null : number(n);
const filtered = computed(() => Object.values(filters.value).some(Boolean));
const scopeFiltered = computed(() => !!scope.value.server || !!scope.value.integration);
const outdated = computed(() => servers.value.some(s => s.state === 'stale'));
const STATES = { playing: [mark('Playing'), 'ok'], paused: [mark('Paused'), 'info'], buffering: [mark('Buffering'), 'warn'] };
const SERVER_STATES = { ok: [mark('Collecting'), 'ok'], failed: [mark('Not answering'), 'fail'], unsupported: [mark('Not available'), 'off'], stale: [mark('Outdated observation'), 'warn'], unknown: [mark('Awaiting observation'), 'off'], disabled: [mark('Disabled'), 'off'] };
const decisionKnown = s => knownDecision(s) !== 'unknown';
const bandwidthDetail = computed(() => totals.value.streams > 0 ? t('Bandwidth known for :known of :total streams', { known: totals.value.bandwidthKnown, total: totals.value.streams }) + (totals.value.estimated ? ' · ' + t('Estimated from bitrate') : '') : undefined);
watch(scope, () => { filters.value = emptyFilters(); }, { deep: true });
</script>

<template>
    <AppShell :title="t('Live activity')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Live activity')" :description="t('Who is watching right now, as collected from your media servers.')">
                <span class="ca-live" role="status">
                    <span class="cx-dot" :class="failed || outdated || !servers.some(s => s.state === 'ok') ? 'is-fail' : 'is-ok'" aria-hidden="true" />
                    {{ failed ? t('Could not refresh') : outdated ? t('Outdated observation') : data.at ? t('Updated :time', { time: relative(data.at, now) }) : t('Awaiting observation') }}
                </span>
                <button type="button" class="cx-btn ca-tall" :aria-pressed="paused" @click="togglePause">{{ paused ? t('Resume automatic refresh') : t('Pause automatic refresh') }}</button>
                <button type="button" class="cx-btn ca-tall" :disabled="loading" @click="refresh"><RefreshCw :size="15" aria-hidden="true" /> {{ t('Refresh') }}</button>
            </PageHeader>
            <AnalyticsNav :urls="urls" :current="current" />
            <p class="cx-hint" role="status">{{ paused ? t('Automatic refresh paused; observations still expire.') : t('Refreshes every :seconds seconds while this tab is open.', { seconds }) }}</p>

            <p v-if="failed" class="cx-notice is-fail" role="alert"><CircleAlert :size="17" aria-hidden="true" />{{ t('Live activity could not be loaded. The last picture is still shown; Clubarr tries again by itself.') }}</p>

            <div class="cx-actions ms-live-scope" role="group" :aria-label="t('Server scope')">
                <label class="cx-field">{{ t('Server') }}<select v-model="scope.server"><option value="">{{ t('All servers') }}</option><option v-for="s in servers" :key="s.id" :value="String(s.id)">{{ s.name }}</option></select></label>
                <label class="cx-field">{{ t('Integration') }}<select v-model="scope.integration"><option value="">{{ t('All integrations') }}</option><option v-for="type in [...new Set(servers.map(s => s.type))]" :key="type" :value="type">{{ type }}</option></select></label>
                <button v-if="scopeFiltered" class="cx-btn" type="button" @click="scope = { server: '', integration: '' }">{{ t('Clear filters') }}</button>
            </div>
            <p class="cx-hint" role="status">{{ t('Current observations: :measured of :total servers in scope.', { measured: totals.measured, total: totals.servers }) }} {{ t('Metrics cover measured servers only; stream-list filters do not change totals.') }}</p>
            <div class="cx-stats">
                <Kpi :label="t('Active streams')" :value="value(totals.streams)" :icon="Activity" />
                <Kpi :label="t('Identified viewers')" :value="value(totals.viewers)" :icon="Users" :detail="t('Member IDs or server usernames')" />
                <Kpi :label="t('Transcodes')" :value="value(totals.transcode)" :icon="Cpu" :tone="totals.transcode ? 'warn' : undefined" />
                <Kpi :label="t('Direct play')" :value="value(totals.directPlay)" :icon="Play" />
                <Kpi :label="t('Direct stream')" :value="value(totals.directStream)" :icon="AudioLines" />
                <Kpi :label="t('Reported bandwidth')" :value="totals.bandwidthKbps === null ? null : bandwidth(totals.bandwidthKbps, locale())" :icon="Gauge" :detail="bandwidthDetail" :hint="t('No bandwidth or bitrate reported')" />
            </div>
            <p v-if="totals.streams !== null" class="cx-hint">{{ t('Playing: :playing · Paused: :paused · Buffering: :buffering · Unknown playback type: :unknown', { playing: totals.playing, paused: totals.paused, buffering: totals.buffering, unknown: totals.unknown }) }}</p>

            <Panel :title="t('Servers')" :icon="Radio" flush>
                <ul v-if="scopedServers.length" class="cx-list">
                    <li v-for="s in scopedServers" :key="s.id">
                        <div class="cx-list-main">
                            <strong>{{ s.name }}</strong>
                            <span v-if="s.state === 'unsupported'">{{ t('Live sessions not available for this server (e.g. Silo)') }}</span>
                            <span v-else-if="s.state === 'ok'">{{ tc('{1} :count stream|[2,*] :count streams', s.streams) }}</span>
                            <span v-else>{{ t('Current stream count unavailable') }}</span>
                        </div>
                        <StatusBadge :status="SERVER_STATES[s.state]?.[1] ?? 'off'" :label="t(SERVER_STATES[s.state]?.[0] ?? 'Unknown')" />
                        <button v-if="!scope.server" type="button" class="cx-btn" @click="scope.server = String(s.id)">{{ t('View streams') }}</button>
                    </li>
                </ul>
                <EmptyState v-else :icon="Radio" :title="t('No media servers')" :text="t('Live activity appears once a server is connected and has been collected.')" />
            </Panel>

            <Panel :title="t('Streams')" :icon="MonitorPlay">
                <template #actions>
                    <form class="cx-filters" role="search" @submit.prevent>
                        <input v-model="filters.search" type="search" :aria-label="t('Search streams')" :placeholder="t('Search streams')" maxlength="100">
                        <select v-model="filters.user" :aria-label="t('User')"><option value="">{{ t('All users') }}</option><option v-for="[key, label] in viewers" :key="key" :value="key">{{ label }}</option></select>
                        <select v-model="filters.decision" :aria-label="t('Playback type')"><option value="">{{ t('All playback types') }}</option><option v-for="k in ['direct_play', 'direct_stream', 'transcode', 'unknown']" :key="k" :value="k">{{ t(decisionLabel(k)) }}</option></select>
                        <select v-model="filters.client" :aria-label="t('Client')"><option value="">{{ t('All clients') }}</option><option v-for="o in options(s => s.client ?? s.device)" :key="o" :value="o">{{ o }}</option></select>
                        <select v-model="filters.state" :aria-label="t('Playback state')"><option value="">{{ t('All playback states') }}</option><option v-for="k in ['playing', 'paused', 'buffering', 'unknown']" :key="k" :value="k">{{ t(STATES[k]?.[0] ?? 'Unknown') }}</option></select>
                        <label class="checkbox-label"><input v-model="filters.currentOnly" type="checkbox"> {{ t('Current observations only') }}</label>
                    </form>
                </template>
                <p class="cx-hint" role="status">{{ t('Showing :shown of :total session records', { shown: shown.length, total: sessions.length }) }}<template v-if="sessions.some(s => s.stale)"> · {{ t('Includes historical observations') }}</template></p>
                <ul v-if="shown.length" class="ca-sessions">
                    <li v-for="s in shown" :key="s.id" class="ca-session" :class="{ 'is-stale': s.stale }">
                        <Poster :src="s.poster" :name="s.title" size="lg" />
                        <div class="ca-session-body">
                            <h3>{{ s.title }}<small v-if="s.episode" class="cx-hint"> · {{ s.episode }}</small></h3>
                            <div class="ca-session-meta">
                                <span>{{ who(s) }}</span><span>{{ s.server }}</span><span v-if="s.client || s.device">{{ [s.client, s.device, s.platform].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(' / ') }}</span>
                            </div>
                            <div class="ca-badges">
                                <StatusBadge v-if="s.stale" status="warn" :label="t('Outdated observation')" />
                                <StatusBadge v-else :status="STATES[s.state]?.[1] ?? 'off'" :label="t(STATES[s.state]?.[0] ?? 'Unknown')" />
                                <StatusBadge :status="decisionTone(s.decision)" :label="t(decisionLabel(s.decision))" />
                                <span v-if="s.decision === 'transcode' && s.hardware !== null && s.hardware !== undefined" class="cx-chip">{{ s.hardware ? t('Hardware') : t('Software') }}</span>
                                <span v-if="resolutionLabel(s.height)" class="cx-chip">{{ resolutionLabel(s.height) }}</span>
                                <span v-if="s.videoCodec" class="cx-chip">{{ s.videoCodec }}</span>
                                <span v-if="s.audioCodec" class="cx-chip">{{ s.audioCodec }}</span>
                            </div>
                            <p v-if="s.decision === 'transcode' && s.transcodeReason" class="cx-hint">{{ t('Reason: :reason', { reason: s.transcodeReason }) }}</p>
                            <div v-if="progress(s.positionMs, s.durationMs) !== null" class="ca-progress">
                                <span>{{ clock(s.positionMs) }}</span>
                                <Meter :value="progress(s.positionMs, s.durationMs)" :label="t('Progress of :title', { title: s.title })" />
                                <span>{{ clock(s.durationMs) }}</span>
                            </div>
                            <p class="cx-hint">
                                <template v-if="s.bitrateKbps != null">{{ t('Bitrate :value', { value: bandwidth(s.bitrateKbps, locale()) }) }}</template>
                                <template v-if="s.bandwidthKbps != null"> · {{ t('Bandwidth :value', { value: bandwidth(s.bandwidthKbps, locale()) }) }}</template>
                                <template v-if="!decisionKnown(s) && !s.bitrateKbps && !s.bandwidthKbps">{{ t('No technical details reported') }}</template>
                            </p>
                            <p v-if="s.stale" class="cx-hint">{{ t('Historical observation; current playback is not confirmed.') }}</p>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else :icon="MonitorPlay" :title="filtered ? t('No streams match the filters') : totals.streams === 0 ? t('No streams reported by measured servers') : t('No current session details')" :text="filtered ? t('Clear a filter to see more.') : t('Streams show up here a moment after someone presses play.')">
                    <button v-if="filtered" type="button" class="cx-btn" @click="filters = emptyFilters()"><Pause :size="15" aria-hidden="true" /> {{ t('Clear filters') }}</button>
                </EmptyState>
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped>
.ms-live-scope { align-items: flex-end; margin-bottom: .75rem; }
.ms-live-scope .cx-field { flex: 1 1 10rem; }
.ca-session.is-stale { border-style: dashed; }
.cx-filters { flex-wrap: wrap; }
.cx-filters input[type=search] { min-width: 0; max-width: 100%; }
@media (max-width: 600px) { .ms-live-scope .cx-field { flex: 1 1 100%; } .cx-filters > select, .cx-filters > input[type=search] { width: 100%; } }
</style>
