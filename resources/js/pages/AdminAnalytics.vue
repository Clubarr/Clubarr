<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { Activity, AudioLines, Clock3, Film, Gauge, Info, Library, MonitorSmartphone, Play, Plug, Server, TrendingUp, Users } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Donut from '../components/analytics/Donut.vue';
import Heatmap from '../components/analytics/Heatmap.vue';
import Kpi from '../components/analytics/Kpi.vue';
import PageSkeleton from '../components/analytics/PageSkeleton.vue';
import PeriodBar from '../components/analytics/PeriodBar.vue';
import Poster from '../components/analytics/Poster.vue';
import RankBars from '../components/analytics/RankBars.vue';
import SeriesChart from '../components/analytics/SeriesChart.vue';
import { DECISION_KEYS, bandwidth, decisionLabel, decisionTone, sourceLabel } from '../support/analytics.js';
import { number } from '../support/format.js';
import { coveragePercent, rankObserved } from '../support/insightsV2.js';
import { locale, t, tc } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, period: Object, ranges: Array, server: Number, servers: Array, summary: Object, collecting: Boolean, pluginCards: Array, historyReviewUrl: String, historyReview: Object,
});
const hours = v => (v === null || v === undefined ? null : t(':hours h', { hours: new Intl.NumberFormat(locale(), { maximumFractionDigits: 1 }).format(v) }));
const plays = n => tc('{1} :count play|[2,*] :count plays', n);
const bars = (rows, key = 'plays') => rows.filter(r => key === 'plays' || r.hours !== null && r.hours !== undefined).map(r => ({ label: r.name, value: r[key], text: key === 'hours' ? hours(r.hours) : plays(r.plays), sub: key === 'hours' ? plays(r.plays) : hours(r.hours) }));
const trend = computed(() => props.summary?.trend ?? []);
const metric = ref('both');
const ranking = ref('plays');
const rankedTitles = computed(() => rankObserved(props.summary?.titles, ranking.value));
const rankedLibraries = computed(() => rankObserved(props.summary?.libraries, ranking.value));
const watchCoverage = computed(() => coveragePercent(props.summary?.coverage?.watchTimeKnown, props.summary?.coverage?.plays));
const trendSeries = computed(() => [
    ...(metric.value !== 'hours' ? [{ name: t('Plays'), data: trend.value.map(r => r.plays), area: true }] : []),
    ...(metric.value !== 'plays' ? [{ name: t('Hours watched'), data: trend.value.map(r => r.hours), tone: 'info', axis: metric.value === 'both' ? 1 : 0 }] : []),
]);
const decisions = computed(() => DECISION_KEYS.map(k => ({ name: t(decisionLabel(k)), value: props.summary?.decisions?.[k] ?? 0, tone: decisionTone(k) === 'off' ? 'off' : decisionTone(k) })));
const sources = computed(() => Object.entries(props.summary?.sources ?? {}).map(([k, v]) => ({ label: t(sourceLabel(k)), value: v, text: plays(v) })).sort((a, b) => b.value - a.value));
const serversBars = computed(() => (props.summary?.servers ?? []).map(s => ({ label: s.name, value: s.plays, text: plays(s.plays), sub: [s.type, hours(s.hours)].filter(Boolean).join(' · ') })));
const hint = { hours: t('Only plays where the source reported the watch time are counted.'), peak: t('Needs live activity collected from your servers.') };
</script>

<template>
    <AppShell :title="t('Analytics')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Analytics')" :description="t('What your members watch, from what Clubarr has seen and imported.')" />
            <AnalyticsNav :urls="urls" :current="current" />
            <Panel v-if="historyReviewUrl" title="History overlap review">
                <p>Compare recent native and Tracearr history. Possible overlaps are not confirmed duplicates; no history is changed.</p>
                <Link :href="historyReviewUrl">Review the last seven days</Link>
                <template v-if="historyReview">
                    <p v-if="historyReview.truncated">Bounded review: only a subset is shown.</p>
                    <p v-if="!historyReview.pairs.length">No matching overlaps found in the reviewed records.</p>
                    <ul v-else>
                        <li v-for="pair in historyReview.pairs" :key="pair.native_id + ':' + pair.tracearr_id">
                            {{ pair.title }} · member #{{ pair.member_id }} · server #{{ pair.server_id }} — {{ pair.native_source }} #{{ pair.native_id }} ({{ pair.native_at }}) / Tracearr #{{ pair.tracearr_id }} ({{ pair.tracearr_at }})
                        </li>
                    </ul>
                </template>
            </Panel>
            <PeriodBar :period="period" :ranges="ranges" :url="urls.analytics" :servers="servers" :server="server" />

            <p v-if="!collecting" class="cx-notice is-info" role="status"><Info data-icon-role="feedback" aria-hidden="true" />{{ t('Statistics start collecting automatically. Until the first collection has run, there is nothing to show. To bring in older history from Tracearr or Tautulli, run the clubarr:import-activity command.') }}</p>

            <Deferred data="summary">
                <template #fallback><PageSkeleton /></template>
                <template v-if="summary">
                    <div class="cx-stats">
                        <Kpi :label="t('Plays')" :value="number(summary.totals.plays)" :icon="Play" :current="summary.totals.plays" :previous="summary.previous.plays" />
                        <Kpi :label="t('Hours watched')" :value="summary.totals.hours === null ? null : number(summary.totals.hours)" :icon="Clock3" :current="summary.totals.hours" :previous="summary.previous.hours" :hint="hint.hours" />
                        <Kpi :label="t('Unique viewers')" :value="number(summary.totals.users)" :icon="Users" :current="summary.totals.users" :previous="summary.previous.users" />
                        <Kpi :label="t('Peak streams')" :value="summary.totals.peakStreams === null ? null : number(summary.totals.peakStreams)" :icon="Activity" :current="summary.totals.peakStreams" :previous="summary.previous.peakStreams" :hint="hint.peak" />
                        <Kpi :label="t('Peak bandwidth')" :value="summary.totals.peakBandwidthKbps === null ? null : bandwidth(summary.totals.peakBandwidthKbps, locale())" :icon="Gauge" :current="summary.totals.peakBandwidthKbps" :previous="summary.previous.peakBandwidthKbps" :hint="hint.peak" />
                        <Kpi :label="t('Average bandwidth')" :value="summary.totals.avgBandwidthKbps === null ? null : bandwidth(summary.totals.avgBandwidthKbps, locale())" :icon="AudioLines" :current="summary.totals.avgBandwidthKbps" :previous="summary.previous.avgBandwidthKbps" :hint="hint.peak" />
                    </div>

                    <p v-if="watchCoverage !== null" class="cx-hint" role="status">{{ t('Watch time reported for :known of :total plays (:percent%).', { known: summary.coverage.watchTimeKnown, total: summary.coverage.plays, percent: watchCoverage }) }}</p>
                    <Panel :title="t('Plays and hours over time')" :icon="TrendingUp">
                        <template #actions><label class="cx-field">{{ t('Chart metric') }}<select v-model="metric"><option value="both">{{ t('Plays and hours') }}</option><option value="plays">{{ t('Plays') }}</option><option value="hours">{{ t('Hours watched') }}</option></select></label></template>
                        <SeriesChart v-if="trend.length" :label="t('Plays and hours over time')" :labels="trend.map(r => r.label)"
                            :series="trendSeries" />
                        <EmptyState v-else :icon="TrendingUp" :title="t('No plays in this period')" :text="t('Choose a longer period, or wait for the first plays to be collected.')" />
                    </Panel>

                    <div class="cx-grid cx-grid-2">
                        <Panel :title="t('When people watch')" :description="t('Plays by weekday and hour.')" :icon="Clock3">
                            <Heatmap v-if="summary.totals.plays" :data="summary.heatmap" :label="t('Plays by weekday and hour')" />
                            <EmptyState v-else :icon="Clock3" :title="t('No plays in this period')" />
                        </Panel>
                        <Panel :title="t('How it is played')" :description="t('Direct play, direct stream or transcode.')" :icon="Film">
                            <Donut v-if="decisions.some(d => d.value)" :items="decisions" :label="t('Playback types')" />
                            <EmptyState v-else :icon="Film" :title="t('No plays in this period')" />
                        </Panel>
                    </div>

                    <div class="cx-grid cx-grid-2">
                        <Panel :title="t('Most played titles')" :description="t('Ranking within the returned top titles and libraries.')" :icon="Film" flush>
                            <template #actions><label class="cx-field">{{ t('Sort by') }}<select v-model="ranking"><option value="plays">{{ t('Plays') }}</option><option value="hours">{{ t('Hours watched') }}</option></select></label></template>
                            <ol v-if="summary.titles.length" class="cx-list">
                                <li v-for="(title, i) in rankedTitles" :key="title.name">
                                    <span class="ca-rank" aria-hidden="true">{{ i + 1 }}</span>
                                    <Poster :src="title.poster" :name="title.name" />
                                    <div class="cx-list-main"><strong>{{ title.name }}</strong><span>{{ [title.type, hours(title.hours)].filter(Boolean).join(' · ') }}</span></div>
                                    <span class="cx-list-aside">{{ plays(title.plays) }}</span>
                                </li>
                            </ol>
                            <EmptyState v-else :icon="Film" :title="t('No titles yet')" />
                        </Panel>
                        <Panel :title="t('Libraries')" :icon="Library" flush>
                            <RankBars v-if="bars(rankedLibraries, ranking).length" :items="bars(rankedLibraries, ranking)" />
                            <EmptyState v-else :icon="Library" :title="t('No library data')" :text="t('Not every source reports the library.')" />
                        </Panel>
                    </div>

                    <div class="cx-grid cx-grid-3">
                        <Panel :title="t('Clients and devices')" :icon="MonitorSmartphone" flush>
                            <RankBars v-if="summary.devices.length" :items="bars(summary.devices)" />
                            <EmptyState v-else :icon="MonitorSmartphone" :title="t('No client data')" />
                        </Panel>
                        <Panel :title="t('Platforms')" :icon="MonitorSmartphone" flush>
                            <RankBars v-if="summary.platforms.length" :items="bars(summary.platforms)" />
                            <EmptyState v-else :icon="MonitorSmartphone" :title="t('No platform data')" />
                        </Panel>
                        <Panel :title="t('Where the data comes from')" :description="t('Plays by source.')" :icon="Info" flush>
                            <RankBars v-if="sources.length" :items="sources" />
                            <EmptyState v-else :icon="Info" :title="t('No plays in this period')" />
                        </Panel>
                    </div>

                    <Panel :title="t('Per server')" :description="t('All servers in the selected period, regardless of the overview server filter.')" :icon="Server" flush>
                        <RankBars v-if="serversBars.length" :items="serversBars" />
                        <EmptyState v-else :icon="Server" :title="t('No media servers')" />
                    </Panel>
                </template>
            </Deferred>

            <Deferred v-if="pluginCards !== null" data="pluginCards">
                <template #fallback><span class="sr-only" role="status">{{ t('Loading plugin cards') }}</span></template>
                <section v-if="pluginCards?.length" :aria-label="t('From plugins')">
                    <h2 class="cx-eyebrow">{{ t('From plugins') }}</h2>
                    <div class="cx-stats">
                        <div v-for="card in pluginCards" :key="card.key" class="cx-stat" :class="card.error ? 'is-fail' : null">
                            <span class="cx-stat-label"><Plug data-icon-role="inline" aria-hidden="true" />{{ card.label }}</span>
                            <template v-if="card.error"><strong class="cx-stat-value">{{ t('Error') }}</strong><span class="cx-stat-detail">{{ t(':plugin could not show this card: :error', { plugin: card.plugin, error: card.error }) }}</span></template>
                            <template v-else>
                                <strong v-if="card.data?.value !== undefined" class="cx-stat-value">{{ card.data.value }}</strong>
                                <span v-if="card.data?.detail" class="cx-stat-detail">{{ card.data.detail }}</span>
                                <span v-for="([label, value], i) in card.data?.items ?? []" :key="i" class="cx-stat-detail">{{ label }}: {{ value }}</span>
                                <span class="cx-stat-detail">{{ card.plugin }}</span>
                            </template>
                        </div>
                    </div>
                </section>
            </Deferred>
        </div>
    </AppShell>
</template>
