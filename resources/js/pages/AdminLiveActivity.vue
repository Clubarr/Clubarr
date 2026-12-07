<script setup>
import { Activity, AudioLines, CircleAlert, Cpu, Gauge, MonitorPlay, Pause, Play, Radio, RefreshCw, Users } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Meter from '../components/admin/Meter.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Kpi from '../components/analytics/Kpi.vue';
import Poster from '../components/analytics/Poster.vue';
import { bandwidth, clock, decisionLabel, decisionTone, progress, resolutionLabel, totalBandwidth } from '../support/analytics.js';
import { number, relative } from '../support/format.js';
import { locale, mark, t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, activity: Object, interval: Number, period: Object, ranges: Array });

const data = ref(props.activity);
const failed = ref(false);
const loading = ref(false);
const now = ref(Date.now());
const seconds = Math.max(15, Number(props.interval) || 30);
let timer;
let ticker;
let controller;

async function refresh() {
    clearTimeout(timer);
    controller?.abort();
    controller = new AbortController();
    loading.value = true;
    try {
        const response = await fetch(props.urls.liveData, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
        if (!response.ok) throw new Error(String(response.status));
        data.value = await response.json();
        failed.value = false;
    } catch (error) {
        if (error.name === 'AbortError') return;
        failed.value = true;
    } finally {
        loading.value = false;
    }
    if (!document.hidden) timer = setTimeout(refresh, seconds * 1000);
}
// A hidden tab stops asking; coming back asks at once.
function visibility() {
    if (document.hidden) { clearTimeout(timer); controller?.abort(); } else refresh();
}
onMounted(() => {
    if (props.urls?.liveData) timer = setTimeout(refresh, seconds * 1000);
    ticker = setInterval(() => { now.value = Date.now(); }, 10000);
    document.addEventListener('visibilitychange', visibility);
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    clearInterval(ticker);
    controller?.abort();
    document.removeEventListener('visibilitychange', visibility);
});

const filters = ref({ server: '', integration: '', user: '', decision: '', client: '' });
const sessions = computed(() => data.value?.sessions ?? []);
const who = s => s.member ?? s.username ?? t('Unknown user');
const options = key => [...new Set(sessions.value.map(s => key(s)).filter(Boolean))].sort((a, b) => String(a).localeCompare(String(b)));
const shown = computed(() => sessions.value.filter(s => (!filters.value.server || String(s.serverId) === filters.value.server) && (!filters.value.integration || s.serverType === filters.value.integration)
    && (!filters.value.user || who(s) === filters.value.user) && (!filters.value.decision || (s.decision ?? 'unknown') === filters.value.decision) && (!filters.value.client || (s.client ?? s.device) === filters.value.client)));
const fresh = computed(() => sessions.value.filter(s => !s.stale));
const count = fn => fresh.value.filter(fn).length;
const bw = computed(() => totalBandwidth(fresh.value));
const filtered = computed(() => Object.values(filters.value).some(Boolean));
const STATES = { playing: [mark('Playing'), 'ok'], paused: [mark('Paused'), 'info'], buffering: [mark('Buffering'), 'warn'] };
const SERVER_STATES = { ok: [mark('Collecting'), 'ok'], failed: [mark('Not answering'), 'fail'], unsupported: [mark('Not available'), 'off'] };
const decisionKnown = s => ['direct_play', 'direct_stream', 'transcode'].includes(s.decision);
</script>

<template>
    <AppShell :title="t('Live activity')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Live activity')" :description="t('Who is watching right now, as collected from your media servers.')">
                <span class="ca-live" role="status">
                    <span class="cx-dot" :class="failed ? 'is-fail' : 'is-ok'" aria-hidden="true" />
                    {{ failed ? t('Could not refresh') : t('Updated :time', { time: relative(data.at, now) }) }}
                </span>
                <button type="button" class="cx-btn ca-tall" :disabled="loading" @click="refresh"><RefreshCw :size="15" aria-hidden="true" /> {{ t('Refresh') }}</button>
            </PageHeader>
            <AnalyticsNav :urls="urls" :current="current" />
            <p class="cx-hint">{{ t('Refreshes every :seconds seconds while this tab is open.', { seconds }) }}</p>

            <p v-if="failed" class="cx-notice is-fail" role="alert"><CircleAlert :size="17" aria-hidden="true" />{{ t('Live activity could not be loaded. The last picture is still shown; Clubarr tries again by itself.') }}</p>

            <div class="cx-stats">
                <Kpi :label="t('Active streams')" :value="number(fresh.length)" :icon="Activity" />
                <Kpi :label="t('Active users')" :value="number(new Set(fresh.map(who)).size)" :icon="Users" />
                <Kpi :label="t('Transcodes')" :value="number(count(s => s.decision === 'transcode'))" :icon="Cpu" :tone="count(s => s.decision === 'transcode') ? 'warn' : undefined" />
                <Kpi :label="t('Direct play')" :value="number(count(s => s.decision === 'direct_play'))" :icon="Play" />
                <Kpi :label="t('Direct stream')" :value="number(count(s => s.decision === 'direct_stream'))" :icon="AudioLines" />
                <Kpi :label="t('Total bandwidth')" :value="bandwidth(bw.kbps, locale())" :icon="Gauge" :detail="bw.estimated && fresh.length ? t('Estimated from bitrate') : undefined" />
            </div>

            <Panel :title="t('Servers')" :icon="Radio" flush>
                <ul v-if="data.servers.length" class="cx-list">
                    <li v-for="s in data.servers" :key="s.id">
                        <div class="cx-list-main">
                            <strong>{{ s.name }}</strong>
                            <span v-if="s.state === 'unsupported'">{{ t('Live sessions not available for this server (e.g. Silo)') }}</span>
                            <span v-else-if="s.state === 'failed'">{{ s.error ?? t('Not answering') }}</span>
                            <span v-else>{{ tc('{1} :count stream|[2,*] :count streams', s.streams ?? 0) }}</span>
                        </div>
                        <StatusBadge :status="SERVER_STATES[s.state]?.[1] ?? 'off'" :label="t(SERVER_STATES[s.state]?.[0] ?? 'Unknown')" />
                    </li>
                </ul>
                <EmptyState v-else :icon="Radio" :title="t('No media servers')" :text="t('Live activity appears once a server is connected and has been collected.')" />
            </Panel>

            <Panel :title="t('Streams')" :icon="MonitorPlay">
                <template #actions>
                    <form class="cx-filters" role="search" @submit.prevent>
                        <select v-model="filters.server" :aria-label="t('Server')"><option value="">{{ t('All servers') }}</option><option v-for="s in data.servers" :key="s.id" :value="String(s.id)">{{ s.name }}</option></select>
                        <select v-model="filters.integration" :aria-label="t('Integration')"><option value="">{{ t('All integrations') }}</option><option v-for="o in options(s => s.serverType)" :key="o" :value="o">{{ o }}</option></select>
                        <select v-model="filters.user" :aria-label="t('User')"><option value="">{{ t('All users') }}</option><option v-for="o in options(who)" :key="o" :value="o">{{ o }}</option></select>
                        <select v-model="filters.decision" :aria-label="t('Playback type')"><option value="">{{ t('All playback types') }}</option><option v-for="k in ['direct_play', 'direct_stream', 'transcode', 'unknown']" :key="k" :value="k">{{ t(decisionLabel(k)) }}</option></select>
                        <select v-model="filters.client" :aria-label="t('Client')"><option value="">{{ t('All clients') }}</option><option v-for="o in options(s => s.client ?? s.device)" :key="o" :value="o">{{ o }}</option></select>
                    </form>
                </template>
                <ul v-if="shown.length" class="ca-sessions">
                    <li v-for="s in shown" :key="s.id" class="ca-session" :class="{ 'is-stale': s.stale }">
                        <Poster :src="s.poster" :name="s.title" size="lg" />
                        <div class="ca-session-body">
                            <h3>{{ s.title }}<small v-if="s.episode" class="cx-hint"> · {{ s.episode }}</small></h3>
                            <div class="ca-session-meta">
                                <span>{{ who(s) }}</span><span>{{ s.server }}</span><span v-if="s.client || s.device">{{ [s.client, s.device, s.platform].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(' / ') }}</span>
                            </div>
                            <div class="ca-badges">
                                <StatusBadge :status="STATES[s.state]?.[1] ?? 'off'" :label="t(STATES[s.state]?.[0] ?? 'Unknown')" />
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
                                <template v-if="s.bitrateKbps">{{ t('Bitrate :value', { value: bandwidth(s.bitrateKbps, locale()) }) }}</template>
                                <template v-if="s.bandwidthKbps"> · {{ t('Bandwidth :value', { value: bandwidth(s.bandwidthKbps, locale()) }) }}</template>
                                <template v-if="!decisionKnown(s) && !s.bitrateKbps && !s.bandwidthKbps">{{ t('No technical details reported') }}</template>
                            </p>
                            <p v-if="s.stale" class="cx-hint">{{ t('Not seen in the last collection. Last seen :time.', { time: relative(data.at, now) }) }}</p>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else :icon="MonitorPlay" :title="filtered ? t('No streams match the filters') : t('Nothing is playing right now')" :text="filtered ? t('Clear a filter to see more.') : t('Streams show up here a moment after someone presses play.')">
                    <button v-if="filtered" type="button" class="cx-btn" @click="filters = { server: '', integration: '', user: '', decision: '', client: '' }"><Pause :size="15" aria-hidden="true" /> {{ t('Clear filters') }}</button>
                </EmptyState>
            </Panel>
        </div>
    </AppShell>
</template>
