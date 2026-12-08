<script setup>
import { Activity, CirclePlay, RefreshCw } from 'lucide-vue-next';
import { Link } from '@inertiajs/vue3';
import { computed, onMounted, onBeforeUnmount, ref } from 'vue';
import Panel from './Panel.vue';
import StatusBadge from './StatusBadge.vue';
import { bandwidth, decisionLabel, decisionTone, progress, resolutionLabel } from '../../support/analytics.js';
import { number, relative } from '../../support/format.js';
import { compactLivePicture } from '../../support/dashboardLive.js';

const props = defineProps({ url: String, detailsUrl: String, interval: Number });
const data = ref(null);
const failed = ref(false);
const loading = ref(false);
const now = ref(Date.now());
const seconds = Math.max(15, Number(props.interval) || 60);
const picture = computed(() => compactLivePicture(data.value, now.value, seconds, failed.value));
const totals = computed(() => picture.value.totals);
const serverStates = {
    ok: ['Collecting', 'ok'], failed: ['Not answering', 'fail'], unsupported: ['Not supported', 'off'],
    stale: ['Outdated', 'warn'], unknown: ['Awaiting observation', 'off'], disabled: ['Disabled', 'off'],
};
let timer, ticker, controller;
let disposed = false;

async function refresh() {
    if (disposed || document.hidden || !props.url || loading.value) return;
    clearTimeout(timer);
    const request = new AbortController();
    controller = request;
    loading.value = true;
    const timeout = setTimeout(() => request.abort(), 15000);
    try {
        const response = await fetch(props.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: request.signal });
        if (!response.ok || response.redirected) {
            if ([401, 403, 419].includes(response.status) || response.redirected) data.value = null;
            throw new Error('Unavailable');
        }
        const result = await response.json();
        if (!Array.isArray(result.servers) || !Array.isArray(result.preview) || !result.totals || !Number.isInteger(result.currentRecords) || !Number.isInteger(result.historical)) throw new Error('Invalid snapshot');
        if (disposed || controller !== request) return;
        if (request.signal.aborted) throw new Error('Refresh timed out');
        data.value = result;
        failed.value = false;
    } catch {
        if (!disposed && controller === request && !document.hidden) {
            failed.value = true;
            if (request.signal.aborted) data.value = null;
        }
    } finally {
        clearTimeout(timeout);
        if (!disposed && controller === request) {
            loading.value = false;
            now.value = Date.now();
            if (!document.hidden) timer = setTimeout(refresh, seconds * 1000);
        }
    }
}
function visibility() {
    now.value = Date.now();
    if (document.hidden) {
        clearTimeout(timer);
        controller?.abort();
        controller = null;
        loading.value = false;
    } else refresh();
}
onMounted(() => {
    refresh();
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
</script>

<template>
    <Panel title="Live activity" :icon="Activity" description="Latest collected playback · no direct server polling">
        <template #actions>
            <button type="button" class="cx-btn live-refresh" :disabled="loading" @click="refresh"><RefreshCw :size="16" aria-hidden="true" /> Refresh</button>
            <Link v-if="detailsUrl" :href="detailsUrl" class="cx-link">Full activity</Link>
        </template>
        <div class="live-body">
            <p class="cx-hint" role="status">{{ failed ? 'Refresh failed; current counts unavailable' : !data ? 'Awaiting activity' : data.at ? 'Collected ' + relative(data.at, now) : 'Awaiting collection' }} · Refresh every {{ seconds }}s while visible</p>
            <div class="live-metrics">
                <div><small>Active streams</small><strong>{{ number(totals.streams) }}</strong></div>
                <div><small>Direct play</small><strong>{{ number(totals.directPlay) }}</strong></div>
                <div><small>Direct stream</small><strong>{{ number(totals.directStream) }}</strong></div>
                <div><small>Transcodes</small><strong>{{ number(totals.transcode) }}</strong></div>
            </div>
            <p v-if="data" class="cx-hint">{{ totals.measured }} of {{ totals.servers }} servers measured. <template v-if="totals.streams !== null">{{ totals.unknown }} streams with unknown playback type.</template></p>
            <p v-if="totals.bandwidthKbps !== null && totals.streams > 0" class="cx-hint">Reported bandwidth: {{ bandwidth(totals.bandwidthKbps) }} · {{ totals.bandwidthKnown }} of {{ totals.streams }} streams<template v-if="totals.estimated"> · includes bitrate estimates</template></p>
            <ul v-if="picture.servers.length" class="live-servers" aria-label="Playback coverage">
                <li v-for="server in picture.servers" :key="server.id">
                    <div><strong>{{ server.name }}</strong><small>{{ server.type }}<template v-if="server.state === 'ok'"> · {{ server.streams }} streams</template></small></div>
                    <StatusBadge :status="serverStates[server.state]?.[1] ?? 'off'" :label="serverStates[server.state]?.[0] ?? 'Unknown'" />
                </li>
            </ul>
            <ul v-if="picture.preview.length" class="live-sessions" aria-label="Current playback preview">
                <li v-for="session in picture.preview" :key="session.id">
                    <CirclePlay :size="19" aria-hidden="true" />
                    <div class="session-copy">
                        <strong>{{ session.title || 'Unknown title' }}<template v-if="session.episode"> · {{ session.episode }}</template></strong>
                        <small>{{ [session.member ?? session.username, session.server, session.client ?? session.device].filter(Boolean).join(' · ') }}</small>
                        <div class="session-facts"><StatusBadge :status="decisionTone(session.decision)" :label="decisionLabel(session.decision)" /><small v-if="resolutionLabel(session.height)">{{ resolutionLabel(session.height) }}</small><small v-if="session.state">{{ session.state }}</small></div>
                        <progress v-if="progress(session.positionMs, session.durationMs) !== null" :value="progress(session.positionMs, session.durationMs)" max="100" :aria-label="'Playback progress for ' + (session.title || 'stream')" />
                    </div>
                </li>
            </ul>
            <p v-else class="cx-hint">{{ totals.streams === 0 ? 'No streams reported by measured servers.' : 'No current session details available.' }}</p>
            <p v-if="picture.remaining || picture.historical" class="cx-hint"><template v-if="picture.remaining">{{ picture.remaining }} more current session records. </template><template v-if="picture.historical">{{ picture.historical }} historical records excluded from current counts.</template></p>
        </div>
    </Panel>
</template>

<style scoped>
.live-body { display: grid; gap: .75rem; min-width: 0; }
.live-body p { margin: 0; overflow-wrap: anywhere; }
.live-refresh { min-height: 44px; }
.live-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 7rem), 1fr)); gap: .55rem; }
.live-metrics > div { display: grid; gap: .3rem; padding: .7rem; border: 1px solid var(--cx-line); border-radius: .6rem; background: var(--cx-surface-2); }
.live-metrics strong { font-size: 1.65rem; font-variant-numeric: tabular-nums; }
.live-body small { color: var(--cx-muted); overflow-wrap: anywhere; }
.live-servers, .live-sessions { display: grid; gap: .55rem; list-style: none; padding: 0; margin: 0; min-width: 0; }
.live-servers li, .live-sessions li { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: .65rem; padding: .7rem; border: 1px solid var(--cx-line); border-radius: .65rem; min-width: 0; }
.live-servers li > div, .session-copy { display: grid; gap: .35rem; min-width: 0; overflow-wrap: anywhere; flex: 1; }
.live-sessions li { flex-wrap: nowrap; justify-content: flex-start; }
.live-sessions li > svg { flex: none; color: var(--cx-accent-ink); }
.session-facts { display: flex; align-items: center; flex-wrap: wrap; gap: .4rem; }
progress { width: 100%; height: .45rem; accent-color: var(--cx-accent); }
</style>
