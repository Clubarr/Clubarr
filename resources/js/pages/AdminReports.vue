<script setup>
import { Deferred, router } from '@inertiajs/vue3';
import { ArrowDownRight, ArrowRight, ArrowUpRight, Download, FileJson, FileSpreadsheet, Mail } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import PageSkeleton from '../components/analytics/PageSkeleton.vue';
import PeriodBar from '../components/analytics/PeriodBar.vue';
import { changePct } from '../support/analytics.js';
import { sectionUrl } from '../support/insightsV2.js';
import { date, number } from '../support/format.js';
import { mark, t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, period: Object, ranges: Array, report: Object, schedule: String, subscribed: Boolean, mailEnabled: Boolean });

// Each section, in order; the server leaves out those this admin may not see.
const SECTIONS = [['streaming', mark('Streaming')], ['members', mark('Members')], ['requests', mark('Requests')], ['servers', mark('Servers')], ['integrations', mark('Integrations')], ['automation', mark('Automation')], ['alerts', mark('Alerts')]];
const METRICS = {
    plays: mark('Plays'), hours: mark('Hours watched'), users: mark('Unique viewers'), peakStreams: mark('Peak streams'), peakBandwidthKbps: mark('Peak bandwidth (kbps)'), avgBandwidthKbps: mark('Average bandwidth (kbps)'),
    members: mark('Members'), active: mark('Active'), inactive: mark('Inactive'), new: mark('New in period'), ended: mark('Access ended'), endingSoon: mark('Ending in 30 days'), watching: mark('Watching in period'),
    retention: mark('Retention (%)'), onboarding: mark('Onboarding completed (%)'), requests: mark('Requests'), previous: mark('Previous period'), waiting: mark('Waiting'), available: mark('Available'),
    declined: mark('Declined'), cancelled: mark('Cancelled'), expired: mark('Expired'), seerr: mark('Sent to Seerr'), avgHours: mark('Average time to available (hours)'),
    runs: mark('Runs'), succeeded: mark('Succeeded'), failed: mark('Failed'), successRate: mark('Success rate (%)'), failureRate: mark('Failure rate (%)'), avgSeconds: mark('Average run time (seconds)'), retries: mark('Retries'),
    info: mark('Information alerts'), warning: mark('Warning alerts'), critical: mark('Critical alerts'),
};
const SCHEDULES = { off: mark('Off'), daily: mark('Every day'), weekly: mark('Every Monday'), monthly: mark('First of the month') };
const sections = computed(() => SECTIONS.filter(([key]) => props.report?.sections?.[key]).map(([key, label]) => ({ key, label, ...props.report.sections[key] })));
const selected = ref('all');
const chosen = computed(() => sections.value.some(s => s.key === selected.value) ? selected.value : 'all');
const visibleSections = computed(() => chosen.value === 'all' ? sections.value : sections.value.filter(s => s.key === chosen.value));
const rows = s => (Array.isArray(s.current) ? [] : Object.entries(s.current).filter(([k]) => k !== 'previous' || s.key !== 'requests').map(([k, v]) => ({ key: k, label: METRICS[k] ? t(METRICS[k]) : k, current: v, previous: s.previous?.[k] ?? null, compare: !!s.previous })));
const show = v => (v === null || v === undefined ? t('Not available') : number(v));
const subscribe = on => router.post(props.urls.subscribe, { on }, { preserveScroll: true });
const setSchedule = e => router.post(props.urls.schedule, { schedule: e.target.value }, { preserveScroll: true });
const percent = (c, p) => changePct(c, p);
</script>

<template>
    <AppShell :title="t('Reports')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Reports')" :description="t('A summary of the period, compared with the one before it.')">
                <a class="cx-btn ca-tall" :href="sectionUrl(urls.csv, chosen)" download><FileSpreadsheet data-icon-role="inline" aria-hidden="true" /> {{ t('Download CSV') }}</a>
                <a class="cx-btn ca-tall" :href="sectionUrl(urls.json, chosen)" download><FileJson data-icon-role="inline" aria-hidden="true" /> {{ t('Download JSON') }}</a>
            </PageHeader>
            <AnalyticsNav :urls="urls" :current="current" />
            <Notice />
            <PeriodBar :period="period" :ranges="ranges" :url="urls.reports" />

            <Panel :title="t('Scheduled report')" :icon="Mail">
                <p v-if="!mailEnabled" class="cx-notice is-warn" role="note">{{ t('Mail is not set up, so no report can be sent until it is.') }}</p>
                <div class="cx-form-grid report-schedule-grid">
                    <label class="cx-check report-schedule-control"><input type="checkbox" :checked="subscribed" @change="subscribe($event.target.checked)"> {{ t('Mail me the scheduled report') }}</label>
                    <label v-if="urls.schedule" class="cx-field">{{ t('How often') }}
                        <select :value="schedule || 'off'" class="report-schedule-control" @change="setSchedule"><option v-for="(label, key) in SCHEDULES" :key="key" :value="key">{{ t(label) }}</option></select>
                    </label>
                </div>
                <p class="cx-hint">{{ t('The schedule is the same for everyone. Each admin chooses whether to get it.') }}</p>
            </Panel>

            <Deferred data="report">
                <template #fallback><PageSkeleton :cards="0" :panels="4" /></template>
                <template v-if="report">
                    <p class="cx-hint">{{ t('Period: :from to :to', { from: date(report.period.from), to: date(report.period.to) }) }}</p>
                    <label class="cx-field">{{ t('Report section') }}<select v-model="selected"><option value="all">{{ t('All sections') }}</option><option v-for="s in sections" :key="s.key" :value="s.key">{{ t(s.label) }}</option></select></label>
                    <p class="cx-hint">{{ t('Downloads use the selected section. Scheduled reports remain unchanged.') }}</p>
                    <Panel v-for="s in visibleSections" :key="s.key" :title="t(s.label)" flush>
                        <template v-if="s.key === 'servers'">
                            <ul v-if="s.current.length" class="cx-list">
                                <li v-for="x in s.current" :key="x.name"><div class="cx-list-main"><strong>{{ x.name }}</strong><span>{{ x.type }}</span></div><span class="cx-list-aside">{{ t('Uptime') }}: {{ x.uptime === null ? t('Not available') : `${x.uptime}%` }}<br>{{ t(':count failed checks', { count: x.failedChecks }) }}</span></li>
                            </ul>
                            <EmptyState v-else :title="t('No media servers')" />
                        </template>
                        <template v-else-if="s.key === 'integrations'">
                            <ul v-if="s.current.length" class="cx-list">
                                <li v-for="x in s.current" :key="x.name"><div class="cx-list-main"><strong>{{ x.name }}</strong><span v-if="x.lastError">{{ x.lastError }}</span></div><StatusBadge :status="x.status" :label="x.status === 'ok' ? t('Working') : t('Failing')" /></li>
                            </ul>
                            <EmptyState v-else :title="t('No integration calls seen yet')" />
                        </template>
                        <template v-else>
                            <div class="ca-compare is-head"><span>{{ t('Measure') }}</span><span>{{ t('This period') }}</span><span>{{ s.previous ? t('Before') : '' }}</span><span>{{ s.previous ? t('Change') : '' }}</span></div>
                            <div v-for="r in rows(s)" :key="r.key" class="ca-compare">
                                <span>{{ r.label }}</span><strong>{{ show(r.current) }}</strong>
                                <span>{{ r.compare ? show(r.previous) : '' }}</span>
                                <span v-if="r.compare">
                                    <template v-if="percent(r.current, r.previous) === null">—</template>
                                    <template v-else><ArrowUpRight v-if="percent(r.current, r.previous) > 0" data-icon-role="metadata" aria-hidden="true" /><ArrowDownRight v-else-if="percent(r.current, r.previous) < 0" data-icon-role="metadata" aria-hidden="true" /><ArrowRight v-else data-icon-role="metadata" aria-hidden="true" /> {{ percent(r.current, r.previous) > 0 ? '+' : '' }}{{ percent(r.current, r.previous) }}%</template>
                                </span><span v-else />
                            </div>
                            <EmptyState v-if="!rows(s).length" :title="s.key === 'alerts' ? t('No alerts opened in this period') : t('Nothing to show')" />
                            <ul v-if="s.key === 'streaming' && s.titles?.length" class="cx-list">
                                <li v-for="x in s.titles" :key="x.name"><div class="cx-list-main"><strong>{{ x.name }}</strong></div><span class="cx-list-aside">{{ t(':count plays', { count: x.plays }) }}</span></li>
                            </ul>
                        </template>
                    </Panel>
                    <EmptyState v-if="!sections.length" :icon="Download" :title="t('Nothing to show')" />
                </template>
            </Deferred>
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminReports.css"></style>
