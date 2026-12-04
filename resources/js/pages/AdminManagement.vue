<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { ArrowRight, ArrowUpRight, Check, CircleAlert } from 'lucide-vue-next';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import AdminLivePlayback from '../components/AdminLivePlayback.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, tools: Array, setup: Array,
    metrics: Array, update: Object, attention: Object, activity: Object, liveUrl: String });

const peak = computed(() => Math.max(1, ...((props.activity?.weeks ?? []).map(week => week.total))));
const playbackModes = { 'direct-play': 'Direct Play', 'direct-stream': 'Direct Stream', transcode: 'Transcoding' };
const bitrate = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
</script>

<template>
    <AppShell title="Management" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Management</h1>
            <Link class="button secondary" :href="urls.overview">Overview <ArrowRight :size="17" /></Link>
        </header>
        <AdminLivePlayback v-if="liveUrl" :url="liveUrl" />

        <section v-if="update" class="surface section management-update" role="status">
            <div>
                <h2>Clubarr {{ update.version }} is available</h2>
                <p class="muted">Current version {{ site.version }}</p>
            </div>
            <a class="button secondary" :href="update.url" target="_blank" rel="noopener noreferrer">Release notes <ArrowUpRight :size="17" /></a>
        </section>

        <Deferred v-if="urls.audit" data="attention">
            <template #fallback><p class="muted" role="status">Checking for pending work…</p></template>
            <section class="surface section">
                <div class="management-update">
                    <h2><CircleAlert :size="19" /> Needs attention</h2>
                    <a v-if="attention.advice" :href="attention.url" class="text-link">{{ attention.advice }}</a>
                </div>
                <ul v-if="attention.rows.length" class="lines">
                    <li v-for="row in attention.rows" :key="row.title">
                        <div><strong>{{ row.title }}</strong><span>{{ row.detail }}</span></div>
                        <a v-if="row.url" class="button secondary" :href="row.url" :aria-label="`Open ${row.title}`">Open <ArrowRight :size="15" /></a>
                    </li>
                </ul>
                <p v-else class="muted">Nothing is waiting for you.</p>
            </section>
        </Deferred>

        <section v-if="setup.length" class="surface section">
            <h2>Getting started</h2>
            <ul class="lines">
                <li v-for="step in setup" :key="step.label">
                    <span v-if="step.done" class="setup-done"><Check :size="17" /> {{ step.label }} <span class="sr-only">(complete)</span></span>
                    <component :is="step.inertia ? Link : 'a'" v-else class="text-link" :href="step.url">{{ step.label }} <ArrowRight :size="15" /></component>
                </li>
            </ul>
        </section>

        <section aria-labelledby="admin-tools">
            <h2 id="admin-tools" class="management-heading">Admin tools</h2>
            <div class="management-groups">
                <section v-for="group in tools" :key="group.label" class="surface section">
                    <h3>{{ group.label }}</h3>
                    <ul class="lines tool-links">
                        <li v-for="tool in group.links" :key="tool.url">
                            <a :href="tool.url"><span>{{ tool.label }}</span><ArrowRight :size="15" aria-hidden="true" /></a>
                        </li>
                    </ul>
                </section>
            </div>
        </section>

        <div class="metric-grid">
            <article v-for="metric in metrics" :key="metric.label" class="surface metric">
                <span>{{ metric.label }}</span>
                <strong>{{ metric.value }}</strong>
                <span v-if="metric.detail">{{ metric.detail }}</span>
            </article>
        </div>

        <Deferred data="activity">
            <template #fallback><p class="muted" role="status">Loading member activity…</p></template>
            <section class="surface section">
                <h2>Members over the last 12 weeks</h2>
                <ul class="chart-key" aria-hidden="true"><li>All members</li><li>New members</li></ul>
                <ol class="management-chart" aria-label="Members by week">
                    <li v-for="week in activity.weeks" :key="week.label">
                        <span class="sr-only">{{ week.label }} · {{ week.total }} members, {{ week.joined }} joined</span>
                        <div aria-hidden="true" class="management-bars" :title="`${week.label} · ${week.total} members · ${week.joined} joined`">
                            <span :style="{ height: `${week.total / peak * 100}%` }"></span>
                            <span :style="{ height: `${week.joined / peak * 100}%` }"></span>
                        </div>
                        <span class="chart-date" aria-hidden="true">{{ week.label }}</span>
                    </li>
                </ol>
            </section>
            <div class="dashboard-grid">
                <section v-if="activity.watching" class="surface section">
                    <h2>Watching now</h2>
                    <ul v-if="activity.watching.now.length" class="lines">
                        <li v-for="(stream, index) in activity.watching.now" :key="index">
                            <div><strong>{{ stream.title }}</strong><span>{{ stream.who }}</span></div>
                            <div class="stream-details">
                                <span class="muted">{{ stream.player }}</span>
                                <template v-if="stream.playback">
                                    <span v-if="stream.playback.state === 'buffering'" class="pill">Buffering reported</span>
                                    <span v-if="stream.playback.mode" class="pill">{{ playbackModes[stream.playback.mode] }}</span>
                                    <small v-if="stream.playback.video || stream.playback.audio" class="muted">{{ [stream.playback.video, stream.playback.audio].filter(Boolean).join(' / ') }}</small>
                                    <small v-if="stream.playback.bitrate" class="muted">{{ bitrate.format(stream.playback.bitrate / 1000) }} Mbps</small>
                                    <small v-if="stream.playback.hwDecode !== null" class="muted">Hardware decoding: {{ stream.playback.hwDecode ? 'yes' : 'no' }}</small>
                                    <small v-if="stream.playback.hwEncode !== null" class="muted">Hardware encoding: {{ stream.playback.hwEncode ? 'yes' : 'no' }}</small>
                                    <small v-if="stream.playback.state === 'buffering' && stream.playback.mode === 'direct-play'" class="muted stream-hint">Buffering during Direct Play. Compare the stream bitrate with the device’s connection speed.</small>
                                    <small v-else-if="stream.playback.state === 'buffering' && stream.playback.mode === 'transcode'" class="muted stream-hint">Buffering during transcoding. Check the Plex transcoder load and the device’s connection speed.</small>
                                </template>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="muted">Nobody is watching right now.</p>
                </section>
                <section v-if="activity.watching" class="surface section">
                    <h2>Most watched in 30 days</h2>
                    <ol v-if="activity.watching.top.length" class="lines">
                        <li v-for="title in activity.watching.top" :key="title.title">
                            <strong>{{ title.title }}</strong><span class="muted">{{ title.people }} viewers</span>
                        </li>
                    </ol>
                    <p v-else class="muted">Nothing watched yet.</p>
                </section>
                <section class="surface section">
                    <h2>Latest events</h2>
                    <ul v-if="activity.events.length" class="lines">
                        <li v-for="event in activity.events" :key="event.id">
                            <div><strong>{{ event.action }}</strong><span v-if="event.actor">{{ event.actor }}</span></div>
                            <span class="muted">{{ event.when }}</span>
                        </li>
                    </ul>
                    <p v-else class="muted">No events yet.</p>
                </section>
            </div>
        </Deferred>
    </AppShell>
</template>

<style scoped>
.stream-hint { flex-basis: 100%; text-align: end; }
.stream-details { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .35rem; }
.management-update { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
.management-heading { margin-bottom: .75rem; }
.management-groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .85rem; }
.tool-links li { padding: 0; }
.tool-links a { flex: 1; display: flex; justify-content: space-between; align-items: center; gap: .5rem; min-height: 2.65rem; }
.tool-links a:hover { color: var(--accent); }
.tool-links svg { flex: none; }
.setup-done { display: inline-flex; gap: .5rem; align-items: center; color: var(--quiet); }
.chart-key { display: flex; flex-wrap: wrap; gap: .8rem; color: var(--quiet); font-size: .8rem; list-style: none; padding: 0; }
.chart-key li::before { content: ''; display: inline-block; height: .6rem; width: .6rem; margin-inline-end: .3rem; background: color-mix(in srgb, var(--accent) 45%, var(--panel)); }
.chart-key li:nth-child(2)::before { background: var(--accent); }
.management-chart { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: .3rem; padding: 0; list-style: none; }
.management-bars { height: 7rem; display: flex; align-items: end; border-bottom: 1px solid var(--line); }
.management-bars span { width: 50%; border-radius: .2rem .2rem 0 0; background: color-mix(in srgb, var(--accent) 45%, var(--panel)); }
.management-bars span + span { background: var(--accent); }
.chart-date { display: block; min-height: 1.15rem; color: var(--quiet); font-size: .68rem; text-align: center; white-space: nowrap; }
@media (max-width: 760px) {
    .chart-date { visibility: hidden; }
    li:nth-child(3n + 1) .chart-date { visibility: visible; text-align: start; }
}
</style>
