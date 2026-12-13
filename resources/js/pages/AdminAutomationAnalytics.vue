<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { Activity, CalendarClock, CircleCheck, CircleX, Hourglass, Repeat, Timer, TriangleAlert, Workflow } from '../../theme/icons.js';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Kpi from '../components/analytics/Kpi.vue';
import PageSkeleton from '../components/analytics/PageSkeleton.vue';
import PeriodBar from '../components/analytics/PeriodBar.vue';
import RankBars from '../components/analytics/RankBars.vue';
import SeriesChart from '../components/analytics/SeriesChart.vue';
import { dateTime, number, relative, seconds } from '../support/format.js';
import { locale, t, tc } from '../support/i18n.js';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, period: Object, ranges: Array, summary: Object, workflowsUrl: String });
const pct = v => (v === null ? null : `${v}%`);
const secs = v => (v === null ? null : new Intl.NumberFormat(locale(), { maximumFractionDigits: 1 }).format(v) + ' s');
</script>

<template>
    <AppShell :title="t('Automation analytics')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Automation analytics')" :description="t('How your workflows perform. Test runs are left out.')">
                <Link v-if="workflowsUrl" class="cx-btn ca-tall" :href="workflowsUrl"><Workflow data-icon-role="inline" aria-hidden="true" /> {{ t('Open workflows') }}</Link>
            </PageHeader>
            <AnalyticsNav :urls="urls" :current="current" />
            <PeriodBar :period="period" :ranges="ranges" :url="urls.analyticsAutomation" />

            <Deferred data="summary">
                <template #fallback><PageSkeleton :cards="7" /></template>
                <template v-if="summary">
                    <div class="cx-stats">
                        <Kpi :label="t('Runs')" :value="number(summary.totals.runs)" :icon="Activity" />
                        <Kpi :label="t('Success rate')" :value="pct(summary.totals.successRate)" :icon="CircleCheck" :hint="t('Needs finished runs.')" />
                        <Kpi :label="t('Failure rate')" :value="pct(summary.totals.failureRate)" :icon="CircleX" :hint="t('Needs finished runs.')" :tone="summary.totals.failed ? 'fail' : undefined" />
                        <Kpi :label="t('Average run time')" :value="secs(summary.totals.avgSeconds)" :icon="Timer" :hint="t('Needs finished runs.')" />
                        <Kpi :label="t('Retries')" :value="number(summary.totals.retries)" :icon="Repeat" />
                        <Kpi :label="t('Waiting')" :value="number(summary.totals.waiting)" :icon="Hourglass" :detail="t('Delayed or awaiting approval')" />
                    </div>

                    <Panel :title="t('Runs over time')" :icon="Activity">
                        <SeriesChart v-if="summary.trend.length" :label="t('Runs and failed runs per day')" :labels="summary.trend.map(r => r.label)"
                            :series="[{ name: t('Runs'), type: 'bar', data: summary.trend.map(r => r.runs - r.failed), stack: 'runs' }, { name: t('Failed'), type: 'bar', tone: 'fail', data: summary.trend.map(r => r.failed), stack: 'runs' }]" />
                        <EmptyState v-else :icon="Activity" :title="t('No runs in this period')" />
                    </Panel>

                    <div class="cx-grid cx-grid-2">
                        <Panel :title="t('Most used workflows')" :icon="Workflow" flush>
                            <ul v-if="summary.workflows.length" class="cx-list">
                                <li v-for="w in summary.workflows" :key="w.id">
                                    <div class="cx-list-main"><strong><Link class="cx-link" :href="w.url">{{ w.name }}</Link></strong><span>{{ tc('{1} :count run|[2,*] :count runs', w.runs) }}<template v-if="w.failed"> · {{ t(':count failed', { count: w.failed }) }}</template></span></div>
                                    <Link class="cx-btn is-sm" :href="w.runsUrl">{{ t('Runs') }}<span class="sr-only"> {{ w.name }}</span></Link>
                                </li>
                            </ul>
                            <EmptyState v-else :icon="Workflow" :title="t('No runs in this period')" />
                        </Panel>
                        <Panel :title="t('Failed steps by type')" :icon="TriangleAlert" flush>
                            <RankBars v-if="summary.failedSteps.length" :items="summary.failedSteps.map(s => ({ label: s.label, value: s.failed, text: tc('{1} :count failure|[2,*] :count failures', s.failed) }))" />
                            <EmptyState v-else :icon="CircleCheck" :title="t('No failed steps')" />
                        </Panel>
                        <Panel :title="t('Slowest runs')" :icon="Timer" flush>
                            <ul v-if="summary.slowest.length" class="cx-list">
                                <li v-for="r in summary.slowest" :key="r.id"><div class="cx-list-main"><strong><Link class="cx-link" :href="r.url">{{ r.workflow }} <span class="cx-hint">#{{ r.id }}</span></Link></strong></div><span class="cx-list-aside">{{ seconds(r.seconds) }}</span></li>
                            </ul>
                            <EmptyState v-else :icon="Timer" :title="t('No finished runs')" />
                        </Panel>
                        <Panel :title="t('Coming up')" :icon="CalendarClock" flush>
                            <ul v-if="summary.upcoming.length" class="cx-list">
                                <li v-for="(u, i) in summary.upcoming" :key="i">
                                    <div class="cx-list-main"><strong><Link class="cx-link" :href="u.url">{{ u.workflow }}</Link></strong><span>{{ u.kind === 'schedule' ? t('Scheduled start') : t('Delayed run continues') }}</span></div>
                                    <span class="cx-list-aside" :title="dateTime(u.at)">{{ relative(u.at) }}</span>
                                </li>
                            </ul>
                            <EmptyState v-else :icon="CalendarClock" :title="t('Nothing is planned')" />
                        </Panel>
                    </div>
                </template>
            </Deferred>
        </div>
    </AppShell>
</template>
