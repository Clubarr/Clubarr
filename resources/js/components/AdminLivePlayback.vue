<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';

const props = defineProps({ url: String });
const snapshot = ref(null);
const samples = ref([]);
const server = ref('');
const failed = ref(false);
let timer;
let pending;

const modes = { 'direct-play': 'Direct Play', 'direct-stream': 'Direct Stream', transcode: 'Transcoding' };
const health = { up: 'Online', down: 'Offline', historical: 'Historical', unknown: 'Status unknown' };
const servers = computed(() => {
    const rows = new Map((snapshot.value?.servers ?? []).map(row => [row.id, { ...row, count: 0 }]));
    for (const stream of snapshot.value?.streams ?? []) {
        const row = rows.get(stream.serverId) ?? { id: stream.serverId, name: stream.server, status: 'unknown', count: 0, reportsStreams: false };
        row.count++;
        rows.set(row.id, row);
    }
    return [...rows.values()];
});
const visible = computed(() => (snapshot.value?.streams ?? []).filter(stream => !server.value || stream.serverId === server.value));
const selectedServer = computed(() => servers.value.find(row => row.id === server.value));
const transcodes = computed(() => visible.value.filter(stream => stream.mode === 'transcode').length);
const bandwidth = computed(() => {
    const rows = visible.value.filter(stream => stream.bitrate !== null);
    return rows.length ? rows.reduce((sum, stream) => sum + stream.bitrate, 0) : null;
});
const chart = computed(() => samples.value.map(sample => {
    const streams = server.value ? (sample.servers[server.value] ?? []) : Object.values(sample.servers).flat();
    const rates = streams.map(stream => stream.bitrate).filter(rate => rate !== null);
    return {
        at: sample.at, count: streams.length, transcodes: streams.filter(stream => stream.mode === 'transcode').length,
        bitrate: streams.length && !rates.length ? null : rates.reduce((sum, rate) => sum + rate, 0) / 1000,
    };
}));
const peak = computed(() => Math.max(1, ...chart.value.map(row => row.count)));
const peakBitrate = computed(() => Math.max(1, ...chart.value.map(row => row.bitrate ?? 0)));
const number = new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 });
const time = value => new Date(value).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit' });

async function refresh() {
    if (pending || document.hidden) return;
    pending = new AbortController();
    const { signal } = pending;
    try {
        const response = await fetch(props.url, { headers: { Accept: 'application/json' }, signal });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (signal.aborted) return;
        failed.value = data.state === 'unavailable';
        snapshot.value = data;
        if (server.value && !selectedServer.value) server.value = '';
        if (data.state !== 'online' || data.updatedAt === samples.value.at(-1)?.at) return;

        const grouped = new Map();
        for (const stream of data.streams) {
            if (!grouped.has(stream.serverId)) grouped.set(stream.serverId, []);
            grouped.get(stream.serverId).push({ mode: stream.mode, bitrate: stream.bitrate });
        }
        samples.value = [...samples.value, { at: data.updatedAt, servers: Object.fromEntries(grouped) }].slice(-20);
    } catch {
        if (!signal.aborted) failed.value = true;
    } finally {
        pending = null;
    }
}

onMounted(() => {
    refresh();
    timer = setInterval(refresh, 15000);
    document.addEventListener('visibilitychange', refresh);
});
onUnmounted(() => {
    clearInterval(timer);
    pending?.abort();
    document.removeEventListener('visibilitychange', refresh);
});
</script>

<template>
    <section class="surface section" aria-labelledby="admin-live">
        <header class="section-heading live-head">
            <div>
                <h2 id="admin-live">Live playback</h2>
                <p v-if="failed" class="muted" role="status">Playback updates are temporarily unavailable.<template v-if="snapshot?.updatedAt"> Last successful update {{ time(snapshot.updatedAt) }}.</template></p>
                <p v-else-if="!snapshot" class="muted" role="status">Loading live playback…</p>
                <p v-else-if="snapshot.state === 'unconfigured'" class="muted">Connect Tracearr or Tautulli under Integrations to see active streams.</p>
                <p v-else-if="snapshot.updatedAt" class="muted">Updated {{ time(snapshot.updatedAt) }}</p>
            </div>
            <label v-if="servers.length > 1">Server
                <select v-model="server"><option value="">All servers</option><option v-for="row in servers" :key="row.id" :value="row.id">{{ row.name }}</option></select>
            </label>
        </header>
        <ul v-if="servers.length" class="lines live-servers">
            <li v-for="row in servers" :key="row.id">
                <div><strong>{{ row.name }}</strong><span>{{ health[row.status] ?? health.unknown }}<template v-if="row.checkedAt"> · Clubarr checked {{ time(row.checkedAt) }}</template></span></div>
                <span class="pill">{{ failed ? 'Live count unavailable' : row.count || row.reportsStreams ? `${row.count} streams` : 'No live stream data' }}</span>
            </li>
        </ul>
        <template v-if="snapshot?.state === 'online' || snapshot?.updatedAt">
            <dl class="live-numbers">
                <div><dt>{{ failed ? 'Last reported streams' : 'Active streams' }}</dt><dd>{{ visible.length }}</dd></div>
                <div><dt>Transcoding</dt><dd>{{ transcodes }}</dd></div>
                <div><dt>Reported bitrate</dt><dd>{{ bandwidth === null ? '—' : number.format(bandwidth / 1000) + ' Mbps' }}</dd></div>
            </dl>
            <div v-if="chart.length" class="live-chart">
                <h3>Streams since opening this page</h3>
                <div class="legend muted"><span><i class="active-bar"></i>Other streams</span><span><i class="transcode-bar"></i>Transcoding</span></div>
                <div class="stack" role="list" aria-label="Recent stream counts">
                    <div v-for="row in chart" :key="row.at" class="slot" role="listitem"
                        :aria-label="`${time(row.at)}: ${row.count} streams, ${row.transcodes} transcoding`" :title="`${time(row.at)} · ${row.count} streams · ${row.transcodes} transcoding`">
                        <span class="active-bar" :style="{ height: ((row.count - row.transcodes) / peak * 100) + '%' }"></span>
                        <span class="transcode-bar" :style="{ height: (row.transcodes / peak * 100) + '%' }"></span>
                    </div>
                </div>
                <div class="chart-labels muted"><span>{{ time(chart[0].at) }}</span><span>{{ time(chart.at(-1).at) }}</span></div>
            </div>
            <div v-if="chart.length" class="live-chart">
                <h3>Reported bitrate since opening this page</h3>
                <div class="stack" role="list" aria-label="Recent reported bitrate">
                    <div v-for="row in chart" :key="row.at" class="slot" role="listitem"
                        :aria-label="`${time(row.at)} · ${row.bitrate === null ? 'Unavailable' : number.format(row.bitrate) + ' Mbps'}`"
                        :title="`${time(row.at)} · ${row.bitrate === null ? 'Unavailable' : number.format(row.bitrate) + ' Mbps'}`">
                        <span v-if="row.bitrate !== null" class="bitrate-bar" :style="{ height: (row.bitrate / peakBitrate * 100) + '%' }"></span>
                    </div>
                </div>
                <div class="chart-labels muted"><span>{{ time(chart[0].at) }}</span><span>{{ time(chart.at(-1).at) }}</span></div>
            </div>
            <h3>{{ failed ? 'Last reported viewers' : 'Who’s watching' }}</h3>
            <ul v-if="visible.length" class="lines">
                <li v-for="stream in visible" :key="stream.id" class="stream">
                    <div><strong>{{ stream.title }}</strong><span>{{ [stream.who, stream.server, stream.player].filter(Boolean).join(' · ') }}</span></div>
                    <div>
                        <span class="pill" :class="{ caution: stream.state === 'buffering' || stream.mode === 'transcode' }">{{ [modes[stream.mode], stream.state].filter(Boolean).join(' · ') || 'Playback details unavailable' }}</span>
                        <span v-if="stream.video || stream.audio || stream.bitrate || stream.height" class="muted">{{ [stream.video, stream.audio, stream.height && stream.height + 'p source', stream.bitrate && number.format(stream.bitrate / 1000) + ' Mbps'].filter(Boolean).join(' · ') }}</span>
                        <span v-if="stream.mode === 'transcode' && stream.hardware" class="muted">Hardware acceleration reported</span>
                        <progress v-if="stream.progress !== null" :value="stream.progress" max="100" :aria-label="stream.title + ' progress'"></progress>
                    </div>
                </li>
            </ul>
            <p v-else-if="!failed" class="muted">{{ selectedServer?.status === 'down' ? 'This server is offline.'
                : selectedServer && !selectedServer.reportsStreams ? 'No live stream data for this server.' : 'No active streams reported.' }}</p>
        </template>
    </section>
</template>

<style scoped>
.live-head, .stream { flex-wrap: wrap; }
.live-head p { margin: 0; }
.live-head label { margin: 0; min-width: min(100%, 12rem); }
.live-numbers { display: grid; grid-template-columns: repeat(auto-fit, minmax(7rem, 1fr)); gap: .75rem; }
.live-numbers dt { color: var(--quiet); font-size: .9rem; }
.live-numbers dd { margin: .2rem 0 0; font-size: 1.45rem; font-weight: 650; }
.live-chart, .live-servers { margin-bottom: 1.25rem; }
.stack { display: grid; grid-template-columns: repeat(20, minmax(0, 1fr)); gap: .25rem; height: 5rem; border-bottom: 1px solid var(--line); }
.slot { display: flex; flex-direction: column-reverse; justify-content: flex-start; }
.active-bar { background: var(--accent); }
.bitrate-bar { background: var(--accent); min-height: 2px; }
.transcode-bar { background: #e68777; }
.legend { display: flex; flex-wrap: wrap; gap: .75rem; margin-bottom: .35rem; font-size: .8rem; }
.legend i { display: inline-block; width: .65rem; height: .65rem; margin-right: .25rem; }
.chart-labels { display: flex; justify-content: space-between; font-size: .8rem; }
.stream progress { display: block; width: min(100%, 10rem); accent-color: var(--accent); }
</style>
