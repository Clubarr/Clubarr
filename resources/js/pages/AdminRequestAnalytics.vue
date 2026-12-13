<script setup>
import { Deferred } from '@inertiajs/vue3';
import { Ban, CalendarX, CircleCheck, Clock3, Film, Gauge, Hourglass, Inbox, Send, ThumbsDown, Users } from '../../theme/icons.js';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Meter from '../components/admin/Meter.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import RequestNav from '../components/admin/RequestNav.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Donut from '../components/analytics/Donut.vue';
import Kpi from '../components/analytics/Kpi.vue';
import PageSkeleton from '../components/analytics/PageSkeleton.vue';
import PeriodBar from '../components/analytics/PeriodBar.vue';
import RankBars from '../components/analytics/RankBars.vue';
import { progressTone } from '../support/analytics.js';
import { number } from '../support/format.js';
import { locale, t, tc } from '../support/i18n.js';
import { requestStatus } from '../support/requestStatus.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, period: Object, ranges: Array, summary: Object });
const TONES = { available: 'ok', partial: 'info', processing: 'info', queued: 'info', declined: 'fail', expired: 'warn', cancelled: 'off', seerr: 'accent', approved: 'info', pending: 'warn' };
const statuses = computed(() => Object.entries(props.summary?.statuses ?? {}).map(([k, v]) => ({ name: k === 'seerr' ? t('Sent to Seerr') : requestStatus(k).label, value: v, tone: TONES[k] ?? 'off' })));
const reqs = n => tc('{1} :count request|[2,*] :count requests', n);
const avg = v => (v === null ? null : t(':hours h', { hours: new Intl.NumberFormat(locale(), { maximumFractionDigits: 1 }).format(v) }));
</script>

<template>
    <AppShell :title="t('Request analytics')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Request analytics')" :description="t('What members ask for and how fast it arrives.')" />
            <AnalyticsNav :urls="urls" :current="current" />
            <RequestNav :urls="urls" :current="current" />
            <PeriodBar :period="period" :ranges="ranges" :url="urls.analyticsRequests" />

            <Deferred data="summary">
                <template #fallback><PageSkeleton :cards="8" /></template>
                <template v-if="summary">
                    <div class="cx-stats">
                        <Kpi :label="t('Requests')" :value="number(summary.totals.requests)" :icon="Inbox" :current="summary.totals.requests" :previous="summary.totals.previous" />
                        <Kpi :label="t('Waiting')" :value="number(summary.totals.waiting)" :icon="Hourglass" />
                        <Kpi :label="t('Available')" :value="number(summary.totals.available)" :icon="CircleCheck" />
                        <Kpi :label="t('Declined')" :value="number(summary.totals.declined)" :icon="ThumbsDown" />
                        <Kpi :label="t('Cancelled')" :value="number(summary.totals.cancelled)" :icon="Ban" />
                        <Kpi :label="t('Expired')" :value="number(summary.totals.expired)" :icon="CalendarX" />
                        <Kpi :label="t('Sent to Seerr')" :value="number(summary.totals.seerr)" :icon="Send" :detail="t('Seerr keeps their status')" />
                        <Kpi :label="t('Average time to available')" :value="avg(summary.totals.avgHours)" :icon="Clock3" :hint="t('Needs requests that have become available.')" />
                    </div>

                    <div class="cx-grid cx-grid-2">
                        <Panel :title="t('Status')" :icon="Gauge">
                            <Donut v-if="statuses.length" :items="statuses" :label="t('Requests by status')" />
                            <EmptyState v-else :icon="Inbox" :title="t('No requests in this period')" />
                        </Panel>
                        <Panel :title="t('Where requests go')" :description="t('Per source.')" :icon="Send" flush>
                            <RankBars v-if="Object.keys(summary.sources).length" :items="Object.entries(summary.sources).map(([k, v]) => ({ label: k, value: v, text: reqs(v) })).sort((a, b) => b.value - a.value)" />
                            <EmptyState v-else :icon="Send" :title="t('No requests in this period')" />
                        </Panel>
                        <Panel :title="t('Most requested titles')" :icon="Film" flush>
                            <ol v-if="summary.titles.length" class="cx-list">
                                <li v-for="(r, i) in summary.titles" :key="r.title">
                                    <span class="ca-rank" aria-hidden="true">{{ i + 1 }}</span>
                                    <div class="cx-list-main"><strong>{{ r.title }}</strong><span>{{ r.type }}</span></div>
                                    <span class="cx-list-aside">{{ tc('{1} :count member|[2,*] :count members', r.members) }}</span>
                                </li>
                            </ol>
                            <EmptyState v-else :icon="Film" :title="t('No requests in this period')" />
                        </Panel>
                        <Panel :title="t('Most active members')" :icon="Users" flush>
                            <RankBars v-if="summary.members.length" :items="summary.members.map(m => ({ label: m.name, value: m.requests, text: reqs(m.requests) }))" />
                            <EmptyState v-else :icon="Users" :title="t('No requests in this period')" />
                        </Panel>
                    </div>

                    <Panel :title="t('Quota use')" :description="t('Members with a weekly limit, over the last 7 days.')" :icon="Gauge" flush>
                        <ul v-if="summary.quota.length" class="cx-list">
                            <li v-for="q in summary.quota" :key="q.id">
                                <div class="cx-list-main"><strong>{{ q.name }}</strong><Meter :value="q.used" :max="q.limit" :warn="80" :fail="100" :label="t(':name: :used of :limit used', { name: q.name, used: q.used, limit: q.limit })" /></div>
                                <span class="cx-list-aside">{{ t(':used of :limit', { used: q.used, limit: q.limit }) }}<template v-if="progressTone(q.used, q.limit) === 'fail'"><br>{{ t('Limit reached') }}</template></span>
                            </li>
                        </ul>
                        <EmptyState v-else :icon="Gauge" :title="t('No members have a weekly limit')" />
                    </Panel>
                </template>
            </Deferred>
        </div>
    </AppShell>
</template>
