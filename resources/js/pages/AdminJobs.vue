<script setup>
import { jobsChartHeight } from '../../theme/geometry.js';
import { Link, router, useForm } from '@inertiajs/vue3';
import { CircleX, History, ListTodo, Play, RotateCcw, Search, Timer, Trash2 } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import BarChart from '../components/admin/BarChart.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import Tabs from '../components/admin/Tabs.vue';
import { date, dateTime, duration, number, relative, seconds } from '../support/format.js';
import { t } from '../support/i18n.js';
import { filterJobs } from '../support/systemMaintenanceV2.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, tab: String, queue: String, status: String, search: String, page: Number,
    database: Boolean, queues: Array, live: Array, failed: Object, history: Array, timings: Array, daily: Object, canRetry: Boolean,
});
const queueLabels = { critical: 'Critical', default: 'Default', bulk: 'Bulk' };
const queueHints = { critical: 'Sign-in mails, invitations and alerts', default: 'Syncs, requests and messages', bulk: 'Newsletters and large batches' };
const statusTone = { done: 'ok', released: 'info', error: 'warn', failed: 'fail' };
const statusLabels = { done: 'Finished', released: 'Retried later', error: 'Error, will retry', failed: 'Failed' };

const query = (extra = {}) => ({ tab: props.tab, queue: props.queue ?? undefined, status: props.status ?? undefined, q: props.search || undefined, ...extra });
const url = (extra = {}) => {
    const params = new URLSearchParams(Object.entries(query(extra)).filter(([, v]) => v !== undefined && v !== null && v !== ''));
    return `${props.urls.jobs}?${params}`;
};
const liveQuery = ref('');
const liveState = ref('');
const visibleLive = computed(() => filterJobs(props.live, liveQuery.value, liveState.value));
const totalFailed = computed(() => props.queues.reduce((sum, q) => sum + q.failed, 0));
const tabs = computed(() => [
    { key: 'current', label: 'Running & waiting', icon: Play, url: url({ tab: 'current', page: undefined, status: undefined, q: undefined }) },
    { key: 'failed', label: 'Failed', icon: CircleX, url: url({ tab: 'failed', page: undefined, status: undefined }), count: totalFailed.value },
    { key: 'history', label: 'History', icon: History, url: url({ tab: 'history', page: undefined, q: undefined }) },
    { key: 'timings', label: 'Timings', icon: Timer, url: url({ tab: 'timings', page: undefined, status: undefined, q: undefined }) },
]);
const chart = computed(() => Object.entries(props.daily ?? {}).map(([day, v]) => ({ label: date(day).replace(/,? \d{4}$/, ''), values: v })));
const term = ref(props.search ?? '');
function filter(extra) {
    router.get(props.urls.jobs, query({ q: term.value || undefined, page: undefined, ...extra }), { preserveState: true, preserveScroll: true });
}
const pages = computed(() => (props.failed ? Math.max(1, Math.ceil(props.failed.total / props.failed.perPage)) : 1));

const action = useForm({ uuid: '', queue: null, confirm: false });
const dialog = ref(null); // { kind: 'retry-all' | 'forget', job? }
function retry(job) {
    if (action.processing || !job.retryable) return;
    action.transform(() => ({ uuid: job.uuid })).post(props.urls.retry, { preserveScroll: true });
}
function confirmDialog() {
    if (action.processing || !dialog.value) return;
    const done = { preserveScroll: true, onSuccess: () => { dialog.value = null; } };
    if (dialog.value.kind === 'forget') action.transform(() => ({ uuid: dialog.value.job.uuid })).post(props.urls.forget, done);
    else action.transform(() => ({ queue: props.queue, confirm: true })).post(props.urls.retryAll, done);
}
</script>

<template>
    <AppShell title="Jobs & queues" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="System" title="Jobs & queues" description="What the queue workers are doing, what failed and how long jobs take. Errors are shown without secrets or addresses." />
        <Notice />
        <p v-if="action.errors.uuid" class="cx-notice is-fail" role="alert">{{ action.errors.uuid }}</p>
        <p v-if="!database" class="cx-notice is-info">The queue does not use the database, so waiting and running jobs can not be listed here. Failed jobs and the history still are.</p>

        <div class="cx-stats">
            <Link v-for="q in queues" :key="q.name" class="cx-stat" :href="url({ queue: queue === q.name ? undefined : q.name, page: undefined })"
                :aria-current="queue === q.name ? 'true' : undefined" >
                <span class="cx-stat-label jobs-queue-label">
                    <span>{{ queueLabels[q.name] ?? q.name }} queue</span>
                    <StatusBadge :status="q.worker.running ? 'ok' : 'fail'" :label="q.worker.running ? 'Worker running' : 'No worker'" />
                </span>
                <strong class="cx-stat-value">{{ q.waiting === null ? '—' : number(q.waiting) }}</strong>
                <span class="cx-stat-detail">
                    waiting<template v-if="q.running"> · {{ number(q.running) }} running</template><template v-if="q.delayed"> · {{ number(q.delayed) }} later</template>
                    <template v-if="q.oldest_wait_seconds > 60"> · oldest {{ seconds(q.oldest_wait_seconds) }}</template>
                    <template v-if="q.failed"> · <span class="cx-error">{{ number(q.failed) }} failed</span></template>
                </span>
                <span class="cx-stat-detail">{{ queueHints[q.name] }}</span>
            </Link>
        </div>

        <Panel title="Jobs per day" :icon="ListTodo" description="Last 14 days, from the job history (all queues)">
            <BarChart v-if="chart.some(d => d.values.done + d.values.failed)" :data="chart" title="Jobs per day, last 14 days" :height="jobsChartHeight"
                :series="[{ key: 'done', label: 'Finished' }, { key: 'failed', label: 'Failed', tone: 'fail' }]" />
            <EmptyState v-else title="No jobs recorded yet" text="Each job is recorded when a worker runs it, and kept for 14 days." />
        </Panel>

        <Tabs :tabs="tabs" :active="tab" label="Job views" />
        <p v-if="queue" class="cx-hint">Showing the {{ queueLabels[queue] ?? queue }} queue only. <Link class="cx-link" :href="url({ queue: undefined, page: undefined })">Show all queues</Link></p>

        <Panel v-if="tab === 'current'" flush>
            <template #actions><form class="cx-filters" role="search" @submit.prevent><input v-model="liveQuery" type="search" maxlength="80" :aria-label="t('Search returned jobs')" :placeholder="t('Search returned jobs')"><select v-model="liveState" :aria-label="t('Status')"><option value="">{{ t('All statuses') }}</option><option value="running">{{ t('Running') }}</option><option value="waiting">{{ t('Waiting') }}</option><option value="delayed">{{ t('Delayed jobs') }}</option></select></form></template>
            <div v-if="visibleLive.length" class="cx-table-wrap" role="region" tabindex="0" aria-label="Current jobs">
                <table>
                    <thead><tr><th scope="col">Job</th><th scope="col">Queue</th><th scope="col">State</th><th scope="col" class="is-num">Attempts</th><th scope="col">Since</th></tr></thead>
                    <tbody>
                        <tr v-for="job in visibleLive" :key="job.id">
                            <td>{{ job.name }}</td>
                            <td>{{ queueLabels[job.queue] ?? job.queue }}</td>
                            <td><StatusBadge :status="job.state === 'running' ? 'info' : 'off'" :label="job.state === 'running' ? 'Running' : job.state === 'delayed' ? 'Later' : 'Waiting'" /></td>
                            <td class="is-num">{{ job.attempts }}</td>
                            <td :title="dateTime(job.since)">{{ job.state === 'delayed' ? `runs ${relative(job.available_at)}` : relative(job.since) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else :icon="Play" :title="live?.length ? t('No matching jobs') : database ? t('The queues are empty') : t('Live queue details unavailable')" />
        </Panel>

        <Panel v-else-if="tab === 'failed'" flush>
            <template #actions>
                <form class="cx-filters" role="search" @submit.prevent="filter()">
                    <input v-model.trim="term" type="search" maxlength="80" placeholder="Job name" aria-label="Search failed jobs by name">
                    <button class="cx-btn"><Search data-icon-role="inline" /> Search</button>
                </form>
                <button v-if="canRetry && failed?.rows.length" type="button" class="cx-btn is-primary"  :disabled="action.processing" @click="dialog = { kind: 'retry-all' }"><RotateCcw data-icon-role="inline" /> Retry all</button>
            </template>
            <div v-if="failed?.rows.length" class="cx-table-wrap" role="region" tabindex="0" aria-label="Failed jobs">
                <table>
                    <thead><tr><th scope="col">Job</th><th scope="col">Queue</th><th scope="col">Error</th><th scope="col">Failed</th><th v-if="canRetry" scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        <tr v-for="job in failed.rows" :key="job.uuid">
                            <td><strong>{{ job.name }}</strong><div class="cx-hint">{{ job.attempts }} attempt(s)</div></td>
                            <td>{{ queueLabels[job.queue] ?? job.queue }}</td>
                            <td><span class="cx-mono jobs-error-text">{{ job.error }}</span></td>
                            <td class="jobs-time" :title="dateTime(job.failed_at)">{{ relative(job.failed_at) }}</td>
                            <td v-if="canRetry">
                                <div class="cx-actions jobs-row-actions">
                                    <button type="button" class="cx-btn is-sm" :disabled="!job.retryable || action.processing" :title="job.retryable ? 'Put it back on its queue' : 'This job no longer exists in this version'"
                                        @click="retry(job)"><RotateCcw data-icon-role="hint" /> Retry</button>
                                    <button type="button" class="cx-btn is-sm is-ghost" :aria-label="`Remove ${job.name}`" @click="dialog = { kind: 'forget', job }"><Trash2 data-icon-role="hint" /></button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else :icon="CircleX" title="No failed jobs" :text="search ? 'Nothing matches that name.' : 'Every job finished or will be retried.'" />
            <template v-if="pages > 1" #footer>
                <nav class="cx-actions" aria-label="Failed job pages">
                    <Link v-if="page > 1" class="cx-btn is-sm" :href="url({ page: page - 1 })" preserve-scroll>Previous</Link>
                    <span>Page {{ page }} of {{ pages }} · {{ number(failed.total) }} failed</span>
                    <Link v-if="page < pages" class="cx-btn is-sm" :href="url({ page: page + 1 })" preserve-scroll>Next</Link>
                </nav>
            </template>
        </Panel>

        <Panel v-else-if="tab === 'history'" flush>
            <template #actions>
                <label class="cx-field jobs-filter-label">Show
                    <select :value="status ?? ''" @change="filter({ status: $event.target.value || undefined })">
                        <option value="">Everything</option>
                        <option v-for="(label, key) in statusLabels" :key="key" :value="key">{{ label }}</option>
                    </select>
                </label>
            </template>
            <div v-if="history?.length" class="cx-table-wrap" role="region" tabindex="0" aria-label="Job history">
                <table>
                    <thead><tr><th scope="col">Job</th><th scope="col">Queue</th><th scope="col">Result</th><th scope="col" class="is-num">Waited</th><th scope="col" class="is-num">Took</th><th scope="col">Started</th></tr></thead>
                    <tbody>
                        <tr v-for="run in history" :key="run.id">
                            <td>{{ run.name }}<div v-if="run.error" class="cx-hint cx-mono jobs-error-text">{{ run.error }}</div></td>
                            <td>{{ queueLabels[run.queue] ?? run.queue }}</td>
                            <td><StatusBadge :status="statusTone[run.status] ?? 'off'" :label="statusLabels[run.status] ?? run.status" /><span v-if="run.attempt > 1" class="cx-hint"> · try {{ run.attempt }}</span></td>
                            <td class="is-num">{{ duration(run.wait_ms) }}</td>
                            <td class="is-num">{{ duration(run.duration_ms) }}</td>
                            <td class="jobs-time" :title="dateTime(run.started_at)">{{ relative(run.started_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else :icon="History" title="No history yet" text="The last 14 days of jobs appear here as workers run them." />
        </Panel>

        <Panel v-else-if="tab === 'timings'" title="Timings per job" description="Last 7 days" flush>
            <div v-if="timings?.length" class="cx-table-wrap" role="region" tabindex="0" aria-label="Job timings">
                <table>
                    <thead><tr><th scope="col">Job</th><th scope="col">Queue</th><th scope="col" class="is-num">Runs</th><th scope="col" class="is-num">Errors</th><th scope="col" class="is-num">Average</th><th scope="col" class="is-num">95% within</th><th scope="col" class="is-num">Average wait</th></tr></thead>
                    <tbody>
                        <tr v-for="row in timings" :key="row.name">
                            <td>{{ row.name }}</td>
                            <td>{{ row.queue === null ? t('Multiple queues') : queueLabels[row.queue] ?? row.queue }}</td>
                            <td class="is-num">{{ number(row.runs) }}</td>
                            <td class="is-num"><span :class="{ 'cx-error': row.failed }">{{ number(row.errors) }}</span></td>
                            <td class="is-num">{{ duration(row.avg_ms) }}</td>
                            <td class="is-num">{{ duration(row.p95_ms) }}</td>
                            <td class="is-num">{{ duration(row.avg_wait_ms) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else :icon="Timer" title="No timings yet" />
        </Panel>

        <ConfirmDialog :open="!!dialog" :busy="action.processing" :danger="dialog?.kind === 'forget'"
            :title="dialog?.kind === 'forget' ? 'Remove this failed job?' : 'Retry failed jobs?'"
            :confirm-label="dialog?.kind === 'forget' ? 'Remove' : 'Retry'" @close="!action.processing && (dialog = null)" @confirm="confirmDialog">
            <p v-if="dialog?.kind === 'forget'">{{ dialog.job.name }} will not run again, and its error is gone. This can not be undone.</p>
            <p v-else>Up to 100 failed jobs{{ queue ? ` on the ${queueLabels[queue] ?? queue} queue` : '' }} go back on their queues and run again. Jobs that no longer exist in this version are skipped.</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminJobs.css"></style>
