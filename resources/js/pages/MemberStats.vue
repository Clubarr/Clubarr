<script setup>
import { Deferred, Link, router } from '@inertiajs/vue3';
import { ChartNoAxesColumn, Clock3, Eye, Film, MonitorPlay, Play, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import Heatmap from '../components/analytics/Heatmap.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import { t, tc } from '../support/i18n.js';
import { filterTitles } from '../support/memberPortalV3.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, numbers: Object, available: Boolean,
    serverOptions: Array, selectedServer: String, stored: Object, forgetHistoryUrl: String,
});
const range = ref('month');
const switching = ref(false);
const stats = computed(() => props.numbers?.[range.value]);
const titleQuery = ref('');
const visibleTop = computed(() => filterTitles(stats.value?.titles, titleQuery.value));
const visibleRecent = computed(() => filterTitles(stats.value?.recent, titleQuery.value));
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
const topHours = computed(() => Math.max(.1, ...(stats.value?.titles ?? []).map(item => item.hours)));
const hours = value => t(':hours h', { hours: number.format(value) });
const plays = count => tc('{1} :count play|[2,*] :count plays', count);

const confirming = ref(false);
const forgetting = ref(false);
function forget() {
    forgetting.value = true;
    router.post(props.forgetHistoryUrl, {}, { preserveScroll: true, onFinish: () => { forgetting.value = false; confirming.value = false; } });
}
const minutes = value => t(':minutes min', { minutes: number.format(value) });
const when = iso => new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));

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
    <AppShell :title="t('Statistics')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('My statistics') }}</h1>
                <p>{{ t('What you watched on your servers, by day and by title.') }}</p>
            </div>
            <div v-if="available" class="mx-head-actions stats-filters">
                <label v-if="serverOptions.length > 1 || selectedServer" class="mx-field stats-server"><span>{{ t('Server') }}</span>
                    <select :value="selectedServer ?? ''" :disabled="switching" @change="changeServer">
                        <option value="">{{ t('All servers') }}</option>
                        <option v-for="server in serverOptions" :key="server.id" :value="server.id">{{ server.name }}</option>
                    </select>
                </label>
                <div class="stats-range" role="group" :aria-label="t('Period')">
                    <button type="button" :aria-pressed="range === 'month'" @click="range = 'month'">{{ t('Last 30 days') }}</button>
                    <button type="button" :aria-pressed="range === 'year'" @click="range = 'year'">{{ t('Last 12 months') }}</button>
                </div>
            </div>
        </header>

        <MxEmpty v-if="!available" compact :icon="ChartNoAxesColumn" :title="t('Viewing statistics are unavailable')" :body="t('Statistics appear when your server is configured to provide viewing history.')">
            <Link class="mx-btn" :href="urls.home">{{ t('Back to home') }}</Link>
        </MxEmpty>
        <Deferred v-else data="numbers">
            <template #fallback><MxSkeleton :lines="5" :label="t('Loading your viewing history…')" /></template>
            <MxEmpty v-if="!stats?.plays" compact :icon="ChartNoAxesColumn" :title="t('No viewing history for this period')" :body="t('Try another server or choose a longer period.')" />
            <template v-else>
                <div class="mx-grid stats-metrics" style="--mx-col: 12rem">
                    <article class="mx-card stats-metric"><Clock3 :size="20" aria-hidden="true" /><strong>{{ hours(stats.hours) }}</strong><span>{{ t('Watch time') }}</span></article>
                    <article class="mx-card stats-metric"><Play :size="20" aria-hidden="true" /><strong>{{ number.format(stats.plays) }}</strong><span>{{ t('Plays') }}</span></article>
                    <article v-if="leadingDevice" class="mx-card stats-metric"><MonitorPlay :size="20" aria-hidden="true" /><strong class="stats-device">{{ leadingDevice }}</strong><span>{{ t('Most used device') }}</span></article>
                </div>

                <MxSection :title="range === 'month' ? t('Watch time by day') : t('Watch time by month')">
                    <div class="mx-card stats-chart">
                        <div class="stats-scale" aria-hidden="true"><span>{{ hours(max) }}</span><span>{{ hours(max / 2) }}</span><span>{{ hours(0) }}</span></div>
                        <ol class="stats-bars" :aria-label="range === 'month' ? t('Hours by date') : t('Hours by month')">
                            <li v-for="bar in bars" :key="bar.date" :title="`${bar.label} · ${hours(bar.hours)}`">
                                <span class="mx-sr">{{ bar.label }}: {{ t(':hours hours', { hours: bar.hours }) }}</span>
                                <span class="stats-bar" aria-hidden="true" :style="{ height: `${bar.hours ? Math.max(2, bar.hours / max * 100) : 0}%` }"></span>
                            </li>
                        </ol>
                        <div class="stats-labels mx-small mx-muted" aria-hidden="true"><span>{{ bars[0]?.label }}</span><span>{{ bars.at(-1)?.label }}</span></div>
                    </div>
                </MxSection>

                <label class="mx-field stats-title-search"><span>{{ t('Search returned viewing titles') }}</span><input v-model="titleQuery" class="mx-input" type="search" maxlength="100"></label>
                <div class="stats-source-grid">
                    <MxSection :title="t('Most watched')">
                        <ol v-if="visibleTop.length" class="mx-card mx-list stats-top">
                            <li v-for="item in visibleTop" :key="item.title">
                                <span class="stats-rank" aria-hidden="true">{{ stats.titles.indexOf(item) + 1 }}</span>
                                <div class="mx-list-main">
                                    <strong class="mx-truncate">{{ item.title }}</strong>
                                    <div class="mx-progress" aria-hidden="true"><span :style="{ width: `${Math.max(3, item.hours / topHours * 100)}%` }" /></div>
                                </div>
                                <span class="stats-value">{{ hours(item.hours) }}</span>
                            </li>
                        </ol>
                        <MxEmpty v-else :icon="Film" :title="stats.titles.length ? t('No matching titles') : t('No titles reported.')" />
                    </MxSection>
                    <MxSection :title="t('Recently watched')">
                        <ul v-if="visibleRecent.length" class="mx-card mx-list">
                            <li v-for="(item, index) in visibleRecent" :key="index">
                                <div class="mx-list-main"><strong class="mx-truncate">{{ item.title }}</strong><span class="mx-muted mx-small">{{ [item.date, item.device].filter(Boolean).join(' · ') }}</span></div>
                            </li>
                        </ul>
                        <MxEmpty v-else :icon="Play" :title="stats.recent.length ? t('No matching titles') : t('No recent titles reported.')" />
                    </MxSection>
                    <MxSection :title="t('Players and devices')">
                        <ul class="mx-card mx-list">
                            <li v-for="(count, label) in stats.platforms" :key="label">
                                <strong class="mx-list-main mx-truncate">{{ label === '?' ? t('Unknown player') : label }}</strong>
                                <span class="stats-value">{{ plays(count) }}</span>
                            </li>
                        </ul>
                    </MxSection>
                    <MxSection v-if="range === 'year' && stats.firstDate" :title="t('Your viewing habits')" :intro="t('Viewing history since :date', { date: stats.firstDate })">
                        <dl class="mx-card mx-facts">
                            <div v-if="stats.favouriteDay"><dt>{{ t('Favourite day') }}</dt><dd>{{ stats.favouriteDay }}</dd></div>
                            <div v-if="stats.favouriteHour"><dt>{{ t('Favourite time') }}</dt><dd>{{ stats.favouriteHour }}</dd></div>
                        </dl>
                    </MxSection>
                </div>
            </template>
        </Deferred>

        <MxSection class="stats-stored" :title="t('Seen by Clubarr')" :intro="t('What Clubarr itself saw you play in the last 30 days. Only you can see this.')">
            <Deferred data="stored">
                <template #fallback><MxSkeleton :lines="4" :label="t('Loading what Clubarr has seen…')" /></template>
                <MxEmpty v-if="!stored?.totals?.allPlays" compact :icon="Eye" :title="t('Clubarr has not seen any plays yet')" :body="t('Plays show up here after you watch something on one of your servers.')" />
                <template v-else>
                    <div class="mx-grid stats-metrics" style="--mx-col: 12rem">
                        <article class="mx-card stats-metric"><Play :size="20" aria-hidden="true" /><strong>{{ number.format(stored.totals.plays) }}</strong><span>{{ t('Plays') }}</span></article>
                        <article class="mx-card stats-metric"><Clock3 :size="20" aria-hidden="true" /><strong>{{ stored.totals.hours === null ? '—' : hours(stored.totals.hours) }}</strong><span>{{ t('Watch time') }}</span></article>
                        <article class="mx-card stats-metric"><Film :size="20" aria-hidden="true" /><strong>{{ number.format(stored.totals.requests) }}</strong><span>{{ t('Requests') }}</span></article>
                    </div>
                    <div class="stats-source-grid">
                        <MxSection :title="t('Recent plays')" :level="3">
                            <ul v-if="stored.recent.length" class="mx-card mx-list">
                                <li v-for="(item, index) in stored.recent.slice(0, 8)" :key="index">
                                    <div class="mx-list-main"><strong class="mx-truncate">{{ item.title }}<template v-if="item.episode"> · {{ item.episode }}</template></strong>
                                        <span class="mx-muted mx-small">{{ [when(item.at), item.server, item.device, item.minutes === null ? null : minutes(item.minutes)].filter(Boolean).join(' · ') }}</span></div>
                                </li>
                            </ul>
                        </MxSection>
                        <MxSection :title="t('Top titles')" :level="3">
                            <ol v-if="stored.titles.length" class="mx-card mx-list stats-top">
                                <li v-for="(item, index) in stored.titles" :key="item.name"><span class="stats-rank" aria-hidden="true">{{ index + 1 }}</span><strong class="mx-list-main mx-truncate">{{ item.name }}</strong><span class="stats-value">{{ plays(item.plays) }}</span></li>
                            </ol>
                        </MxSection>
                        <MxSection :title="t('Devices')" :level="3">
                            <ul v-if="stored.devices.length" class="mx-card mx-list">
                                <li v-for="item in stored.devices" :key="item.name"><strong class="mx-list-main mx-truncate">{{ item.name }}</strong><span class="stats-value">{{ plays(item.plays) }}</span></li>
                            </ul>
                        </MxSection>
                        <MxSection :title="t('When you watch')" :level="3">
                            <div class="mx-card"><Heatmap :data="stored.heatmap" :label="t('Your plays by weekday and hour')" prefix="mx" :height="220" /></div>
                        </MxSection>
                    </div>
                </template>
                <div v-if="forgetHistoryUrl && stored?.totals?.allPlays" class="stats-forget">
                    <button type="button" class="mx-btn mx-btn-danger" @click="confirming = true"><Trash2 :size="18" aria-hidden="true" /> {{ t('Delete my stored viewing history') }}</button>
                </div>
            </Deferred>
        </MxSection>

        <MxDialog :open="confirming" :title="t('Delete my stored viewing history')" @close="confirming = false">
            <p>{{ t('Clubarr will forget every play it has stored for you. This cannot be undone. Your server keeps its own history.') }}</p>
            <template #actions>
                <button type="button" class="mx-btn" @click="confirming = false">{{ t('Cancel') }}</button>
                <button type="button" class="mx-btn mx-btn-danger" :disabled="forgetting" @click="forget">{{ t('Delete history') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped>
.stats-forget { margin-top: 1rem; }
.stats-source-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); align-items: start; gap: 1rem; min-width: 0; }
.stats-source-grid > *, .stats-metrics > * { min-width: 0; }
.stats-title-search { max-width: 28rem; }
.stats-stored { border-top: 1px solid var(--mx-line); padding-top: 1.5rem; }
.stats-source-grid :deep(.mx-list-main) { min-width: 0; }
.stats-source-grid :deep(.mx-list li) { min-width: 0; }
.stats-metrics { grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); }
.stats-filters { flex-wrap: wrap; }
@media (max-width: 480px) { .stats-range { flex-wrap: wrap; } .stats-range button { padding-inline: .7rem; } .stats-server { min-width: 0; } }
.stats-filters { align-items: flex-end; }
.stats-server { min-width: 11rem; }
.stats-range { display: inline-flex; padding: .2rem; border: 1px solid var(--mx-line); border-radius: 999px; background: var(--mx-surface); }
.stats-range button { min-height: 2.5rem; padding: 0 1rem; border: 0; border-radius: 999px; background: transparent; color: var(--mx-muted); font: inherit; font-size: .9375rem; font-weight: 600; cursor: pointer; }
.stats-range button:hover { color: var(--mx-text); }
.stats-range button[aria-pressed="true"] { background: var(--mx-accent); color: var(--mx-on-accent); }
.stats-metric { display: grid; gap: .25rem; align-content: start; }
.stats-metric > svg { color: var(--mx-accent-text); }
.stats-metric strong { font-family: var(--mx-display); font-size: 2rem; line-height: 1.1; letter-spacing: -.03em; font-variant-numeric: tabular-nums; }
.stats-metric span { color: var(--mx-muted); font-size: .875rem; }
.stats-device { overflow-wrap: anywhere; font-size: 1.5rem !important; }
.stats-chart { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: .4rem .75rem; }
.stats-scale { display: flex; flex-direction: column; justify-content: space-between; height: 12rem; color: var(--mx-muted); font-size: .75rem; text-align: end; font-variant-numeric: tabular-nums; }
.stats-bars { display: flex; align-items: stretch; gap: 2px; height: 12rem; margin: 0; padding: 0; list-style: none; border-bottom: 1px solid var(--mx-line-strong); background: linear-gradient(var(--mx-line), var(--mx-line)) center / 100% 1px no-repeat; }
.stats-bars li { position: relative; display: flex; flex: 1 1 0; align-items: flex-end; min-width: 0; }
.stats-bar { display: block; width: 100%; border-radius: 3px 3px 0 0; background: var(--mx-accent); }
.stats-bars li:hover .stats-bar { filter: brightness(1.15); }
.stats-labels { grid-column: 2; display: flex; justify-content: space-between; }
.stats-top { margin: 0; padding-block: .4rem; list-style: none; }
.stats-rank { flex: none; width: 1.5rem; color: var(--mx-faint); font-weight: 700; text-align: center; font-variant-numeric: tabular-nums; }
.stats-value { flex: none; color: var(--mx-muted); font-size: .875rem; font-weight: 600; white-space: nowrap; }
.mx-card.mx-list { padding-block: .4rem; }
</style>
