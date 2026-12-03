<script setup>
import { Deferred, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, Clock3, Film, MonitorPlay, Play } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, numbers: Object, available: Boolean,
    serverOptions: Array, selectedServer: String,
});
const range = ref('month');
const switching = ref(false);
const stats = computed(() => props.numbers?.[range.value]);
const number = new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 });
const day = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' });
const month = new Intl.DateTimeFormat(undefined, { month: 'short', year: '2-digit', timeZone: 'UTC' });
const bars = computed(() => Object.entries(stats.value?.days ?? {}).map(([date, hours]) => ({
    date,
    label: range.value === 'month' ? day.format(new Date(date + 'T00:00:00Z')) : month.format(new Date(date + '-01T00:00:00Z')),
    hours,
})));
const max = computed(() => Math.max(.1, ...bars.value.map(bar => bar.hours)));
const leadingDevice = computed(() => Object.entries(stats.value?.platforms ?? {}).find(([name]) => name !== '?')?.[0]);

function changeServer(event) {
    router.get(props.urls.stats, { server: event.target.value || undefined }, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => { switching.value = true; },
        onFinish: () => { switching.value = false; },
    });
}
</script>

<template>
    <AppShell title="Statistics" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header stats-heading">
            <h1>My statistics</h1>
            <div v-if="available" class="stats-filters">
                <div v-if="serverOptions.length > 1 || selectedServer" class="stats-server">
                    <label for="stats-server">Server</label>
                    <select id="stats-server" :value="selectedServer ?? ''" :disabled="switching" @change="changeServer">
                        <option value="">All servers</option>
                        <option v-for="server in serverOptions" :key="server.id" :value="server.id">{{ server.name }}</option>
                    </select>
                </div>
                <div class="period-picker" role="group" aria-label="Period">
                    <button class="button secondary" type="button" :aria-pressed="range === 'month'" @click="range = 'month'">Last 30 days</button>
                    <button class="button secondary" type="button" :aria-pressed="range === 'year'" @click="range = 'year'">Last 12 months</button>
                </div>
            </div>
        </header>
        <section v-if="!available" class="surface section">
            <h2>Viewing statistics are unavailable</h2>
            <p class="muted">Statistics appear when your server is configured to provide viewing history.</p>
            <Link class="text-link" :href="urls.home">Back to home <ArrowUpRight :size="16" /></Link>
        </section>
        <Deferred v-else data="numbers">
            <template #fallback><p class="surface section muted" role="status">Loading your viewing history…</p></template>
            <section v-if="!stats?.plays" class="surface section">
                <h2>No viewing history for this period</h2>
                <p class="muted">Try another server or choose a longer period.</p>
            </section>
            <template v-else>
                <div class="metric-grid stats-metrics">
                    <article class="surface metric"><Clock3 :size="20" /><strong>{{ number.format(stats.hours) }} h</strong><span>Watch time</span></article>
                    <article class="surface metric"><Play :size="20" /><strong>{{ number.format(stats.plays) }}</strong><span>Plays</span></article>
                    <article v-if="leadingDevice" class="surface metric"><MonitorPlay :size="20" /><strong class="metric-device">{{ leadingDevice }}</strong><span>Most used device</span></article>
                </div>
                <section class="surface section">
                    <h2>{{ range === 'month' ? 'Watch time by day' : 'Watch time by month' }}</h2>
                    <div class="chart-area">
                        <div class="chart-scale" aria-hidden="true"><span>{{ number.format(max) }} h</span><span>{{ number.format(max / 2) }} h</span><span>0 h</span></div>
                        <ol class="viewing-chart" :aria-label="range === 'month' ? 'Hours by date' : 'Hours by month'">
                            <li v-for="bar in bars" :key="bar.date" :title="`${bar.label} · ${number.format(bar.hours)} h`">
                                <span class="sr-only">{{ bar.label }}: {{ number.format(bar.hours) }} hours</span>
                                <span aria-hidden="true" :style="{ height: `${bar.hours ? Math.max(2, bar.hours / max * 100) : 0}%` }"></span>
                            </li>
                        </ol>
                        <div class="chart-labels" aria-hidden="true"><span>{{ bars[0]?.label }}</span><span>{{ bars.at(-1)?.label }}</span></div>
                    </div>
                </section>
                <div class="dashboard-grid">
                    <section class="surface section">
                        <h2><Play :size="20" /> Recently watched</h2>
                        <ul v-if="stats.recent.length" class="lines">
                            <li v-for="(item, index) in stats.recent" :key="index">
                                <div><strong>{{ item.title }}</strong><span class="muted">{{ [item.date, item.device].filter(Boolean).join(' · ') }}</span></div>
                            </li>
                        </ul>
                        <p v-else class="muted">No recent titles reported.</p>
                    </section>
                    <section class="surface section">
                        <h2><MonitorPlay :size="20" /> Players and devices</h2>
                        <ul class="lines">
                            <li v-for="(count, label) in stats.platforms" :key="label"><strong>{{ label === '?' ? 'Unknown player' : label }}</strong><span class="pill">{{ count }} {{ count === 1 ? 'play' : 'plays' }}</span></li>
                        </ul>
                    </section>
                    <section class="surface section">
                        <h2><Film :size="20" /> Most watched</h2>
                        <ul v-if="stats.titles.length" class="lines">
                            <li v-for="item in stats.titles" :key="item.title"><strong>{{ item.title }}</strong><span class="pill">{{ number.format(item.hours) }} h</span></li>
                        </ul>
                        <p v-else class="muted">No titles reported.</p>
                    </section>
                    <section v-if="range === 'year' && stats.firstDate" class="surface section">
                        <h2>Your viewing habits</h2>
                        <p class="muted">Viewing history since {{ stats.firstDate }}</p>
                        <ul class="lines">
                            <li v-if="stats.favouriteDay"><strong>Favourite day</strong><span>{{ stats.favouriteDay }}</span></li>
                            <li v-if="stats.favouriteHour"><strong>Favourite time</strong><span>{{ stats.favouriteHour }}</span></li>
                        </ul>
                    </section>
                </div>
            </template>
        </Deferred>
    </AppShell>
</template>

<style scoped>
.stats-heading { margin-bottom: 1.25rem; }
.stats-heading h1 { margin: 0; }
.stats-filters { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; min-width: 0; }
.stats-server { display: grid; gap: .25rem; font-size: .85rem; min-width: 0; }
.stats-server select { max-width: 100%; }
.stats-metrics { grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); margin-bottom: 1rem; }
.chart-area { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: .35rem .65rem; }
.chart-scale { display: flex; flex-direction: column; justify-content: space-between; font-size: .73rem; color: var(--quiet); text-align: end; }
.chart-area .viewing-chart { border-block: 1px solid var(--line); background: linear-gradient(var(--line), var(--line)) center / 100% 1px no-repeat; }
.chart-area .chart-labels { grid-column: 2; margin-top: 0; }
.metric-device { overflow-wrap: anywhere; }
.lines li > strong { min-width: 0; overflow-wrap: anywhere; }
</style>
