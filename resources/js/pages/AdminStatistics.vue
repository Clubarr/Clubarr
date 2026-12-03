<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import AdminLivePlayback from '../components/AdminLivePlayback.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, summary: Object, enabled: Boolean, days: Number, statsUrl: String, liveUrl: String });
const periods = [7, 30, 90, 365];
const modes = { 'direct-play': 'Direct Play', 'direct-stream': 'Direct Stream', transcode: 'Transcoding', unknown: 'Unavailable' };
const charts = computed(() => {
    if (!props.summary) return [];
    return [
        { label: props.days === 365 ? 'Hours per month' : 'Hours per day', values: Object.entries(props.summary.days), labels: 'date' },
        { label: 'Hours by time of day', values: Object.entries(props.summary.hours_of_day), labels: 'hour' },
    ].map(chart => ({ ...chart, max: Math.max(1, ...chart.values.map(([, value]) => value)) }));
});
const lists = computed(() => props.summary ? [
    { label: 'Playback mode', items: Object.entries(props.summary.modes ?? {}).map(([mode, count]) => ({ name: modes[mode] ?? mode, value: count + ' plays' })) },
    { label: 'Media servers', items: (props.summary.servers ?? []).map(row => ({ name: row.name, value: row.hours + ' h · ' + row.plays + ' plays' })) },
    { label: 'Devices', items: Object.entries(props.summary.platforms).map(([name, value]) => ({ name, value: value + ' plays' })) },
    { label: 'Members who watched most', items: props.summary.people.map(person => ({ name: person.name, value: person.hours + ' h' })) },
    { label: 'Most watched titles', items: props.summary.titles.map(title => ({ name: title.title, value: title.hours + ' h' })) },
] : []);
const dateLabel = date => date.length === 7 ? date : date.slice(5);
</script>

<template>
    <AppShell title="Statistics" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>Statistics</h1>
        <section v-if="!enabled" class="surface section">
            <p>Connect Tracearr or Tautulli to see viewing statistics.</p>
            <Link v-if="urls.integrations" class="text-link" :href="urls.integrations">Open integrations</Link>
        </section>
        <template v-else>
            <AdminLivePlayback v-if="liveUrl" :url="liveUrl" />
            <nav class="row-actions" aria-label="Statistics period">
                <Link v-for="period in periods" :key="period" :href="statsUrl" :data="{ days: period }" class="button"
                    :class="days === period ? 'primary' : 'secondary'" :aria-current="days === period ? 'page' : undefined">{{ period === 365 ? '1 year' : period + ' days' }}</Link>
            </nav>
            <Deferred data="summary">
                <template #fallback><p role="status">Loading viewing statistics…</p></template>
                <template v-if="summary">
                    <div class="summary">
                        <section class="surface section"><h2>Hours watched</h2><strong>{{ summary.hours }}</strong></section>
                        <section class="surface section"><h2>Plays</h2><strong>{{ summary.plays }}</strong></section>
                        <section class="surface section"><h2>Viewers</h2><strong>{{ summary.viewerCount }}</strong></section>
                    </div>
                    <section v-for="chart in charts" :key="chart.label" class="surface section">
                        <h2>{{ chart.label }}</h2>
                        <div class="bars" role="list" :aria-label="chart.label">
                            <div v-for="[key, value] in chart.values" :key="key" role="listitem" class="bar-slot"
                                :aria-label="key + ', ' + value + ' hours'" :title="key + ' · ' + value + ' h'">
                                <span :style="{ height: (value / chart.max * 100) + '%' }"></span>
                            </div>
                        </div>
                        <div v-if="chart.values.length" class="axis muted">
                            <span>{{ chart.labels === 'hour' ? '00:00' : dateLabel(chart.values[0][0]) }}</span>
                            <span>{{ chart.labels === 'hour' ? '23:00' : dateLabel(chart.values.at(-1)[0]) }}</span>
                        </div>
                    </section>
                    <div class="rankings">
                        <section v-for="list in lists" :key="list.label" class="surface section">
                            <h2>{{ list.label }}</h2>
                            <ul v-if="list.items.length" class="lines"><li v-for="(row, index) in list.items" :key="index"><span>{{ row.name }}</span><strong>{{ row.value }}</strong></li></ul>
                            <p v-else class="muted">No plays recorded for this period.</p>
                        </section>
                    </div>
                </template>
            </Deferred>
        </template>
    </AppShell>
</template>

<style scoped>
.summary, .rankings { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: .75rem; }
.summary strong { font-size: 1.65rem; }
.bars { display: flex; gap: 2px; min-height: 6rem; border-bottom: 1px solid var(--line); }
.bar-slot { display: flex; align-items: end; flex: 1; height: 6rem; min-width: 0; }
.bar-slot span { width: 100%; background: var(--accent); border-radius: .2rem .2rem 0 0; }
.axis { display: flex; justify-content: space-between; gap: 1rem; font-size: .8rem; }
.rankings .lines li { overflow-wrap: anywhere; }
</style>
