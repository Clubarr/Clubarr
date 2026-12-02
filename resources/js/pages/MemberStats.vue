<script setup>
import { Deferred } from '@inertiajs/vue3';
import { Clock3, Film, MonitorPlay, Play } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, numbers: Object, available: Boolean });
const range = ref('month');
const stats = computed(() => props.numbers?.[range.value]);
const bars = computed(() => Object.entries(range.value === 'month' ? stats.value?.days ?? {} : stats.value?.hours_of_day ?? [])
    .map(([label, hours]) => ({ label: range.value === 'month' ? label : `${label.padStart(2, '0')}:00`, hours })));
const max = computed(() => Math.max(0.1, ...bars.value.map(bar => bar.hours)));
</script>

<template>
    <AppShell title="Statistics" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>My statistics</h1>
            <div v-if="available" class="period-picker" aria-label="Period">
                <button class="button secondary" type="button" :aria-pressed="range === 'month'" @click="range = 'month'">Last 30 days</button>
                <button class="button secondary" type="button" :aria-pressed="range === 'year'" @click="range = 'year'">Last 12 months</button>
            </div>
        </header>
        <section v-if="!available" class="surface section">
            <h2>Viewing statistics are unavailable</h2>
            <p class="muted">Statistics appear when your server is configured to provide viewing history.</p>
        </section>
        <Deferred v-else data="numbers">
            <template #fallback><p class="muted" role="status">Loading your viewing history…</p></template>
            <section v-if="!stats?.plays" class="surface section">
                <h2>No viewing history for this period</h2>
            </section>
            <template v-else>
                <div class="metric-grid">
                    <article class="surface metric"><Clock3 :size="20" /><strong>{{ stats.hours }} h</strong><span>Watch time</span></article>
                    <article class="surface metric"><Play :size="20" /><strong>{{ stats.plays }}</strong><span>Plays</span></article>
                </div>
                <section v-if="range === 'year' && stats.firstDate" class="surface section">
                    <h2>Your viewing habits</h2>
                    <p class="muted">Viewing history since {{ stats.firstDate }}</p>
                    <ul class="lines">
                        <li v-if="stats.favouriteDay"><strong>Favourite day</strong><span>{{ stats.favouriteDay }}</span></li>
                        <li v-if="stats.favouriteHour"><strong>Favourite time</strong><span>{{ stats.favouriteHour }}</span></li>
                    </ul>
                </section>
                <section class="surface section">
                    <h2>{{ range === 'month' ? 'Watch time per day' : 'When you watch' }}</h2>
                    <ol class="viewing-chart" :aria-label="range === 'month' ? 'Hours by date' : 'Hours by time of day'">
                        <li v-for="bar in bars" :key="bar.label" :title="`${bar.label} · ${bar.hours} h`">
                            <span class="sr-only">{{ bar.label }}: {{ bar.hours }} hours</span>
                            <span aria-hidden="true" :style="{ height: `${Math.max(1, bar.hours / max * 100)}%` }"></span>
                        </li>
                    </ol>
                    <div class="chart-labels" aria-hidden="true"><span>{{ bars[0]?.label }}</span><span>{{ bars.at(-1)?.label }}</span></div>
                </section>
                <div class="dashboard-grid">
                    <section class="surface section">
                        <h2><Film :size="20" /> Most watched</h2>
                        <ul v-if="stats.titles.length" class="lines">
                            <li v-for="item in stats.titles" :key="item.title"><strong>{{ item.title }}</strong><span class="pill">{{ item.hours }} h</span></li>
                        </ul>
                        <p v-else class="muted">No titles reported.</p>
                    </section>
                    <section class="surface section">
                        <h2><MonitorPlay :size="20" /> Players and devices</h2>
                        <ul class="lines">
                            <li v-for="(count, label) in stats.platforms" :key="label"><strong>{{ label === '?' ? 'Unknown player' : label }}</strong><span class="pill">{{ count }} plays</span></li>
                        </ul>
                    </section>
                </div>
            </template>
        </Deferred>
    </AppShell>
</template>
