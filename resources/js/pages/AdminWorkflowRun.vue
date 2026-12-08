<script setup>
import { Link, router, usePoll } from '@inertiajs/vue3';
import { Ban, CheckCheck, CircleAlert, CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Eye, LoaderCircle, RotateCcw, Zap } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { canRetry, isOpen, metaRows, runStatus, stepStatus, triggerLabel, when } from '../support/automation.js';
import { elapsedSeconds, filterSteps, summarizeSteps } from '../support/automationMonitoring.js';
import { dateTime } from '../support/format.js';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, run: Object, steps: Array });

const icons = { succeeded: CircleCheck, failed: CircleX, retrying: RotateCcw, waiting: Clock, preview: Eye, running: LoaderCircle, skipped: CircleMinus, not_reached: CircleDashed };
const open = computed(() => isOpen(props.run.status));
const sweepAll = computed(() => props.run.sweep && props.run.sweepSize > 1);
const rows = computed(() => metaRows(props.run.context?.event?.meta));

const counts = computed(() => summarizeSteps(props.steps));
const stepFilter = ref('all');
const visibleSteps = computed(() => filterSteps(props.steps, stepFilter.value));
const duration = computed(() => elapsedSeconds(props.run.startedAt, props.run.finishedAt ?? (open.value ? props.run.observedAt : null)));
function durationText(seconds) {
    if (seconds === null) return '—';
    if (seconds < 60) return t(':seconds sec', { seconds });
    return t(':minutes min :seconds sec', { minutes: Math.floor(seconds / 60), seconds: seconds % 60 });
}
const mayManage = computed(() => props.run.canManage === true && props.run.workflowEnabled === true);
const retryable = computed(() => mayManage.value && props.run.canRetryRun === true && canRetry(props.run));
const busy = ref(false);
const paused = ref(false);
const visible = ref(true);
const mounted = ref(false);
const polling = usePoll(5000, { only: ['run', 'steps'] }, { autoStart: false });
const refreshing = computed(() => mounted.value && open.value && !paused.value && visible.value && !busy.value);
function visibility() { visible.value = !document.hidden; }
onMounted(() => {
    visibility();
    mounted.value = true;
    document.addEventListener('visibilitychange', visibility);
});
watch(refreshing, active => (active ? polling.start() : polling.stop()));
onBeforeUnmount(() => {
    polling.stop();
    document.removeEventListener('visibilitychange', visibility);
});
const actionError = ref('');
const stopping = ref(null); // false: this run, true: the whole sweep
const post = (url, data = {}, done) => router.post(url, data, { preserveScroll: true, onStart: () => { busy.value = true; actionError.value = ''; }, onError: errors => { actionError.value = Object.values(errors).flat().join(' · '); }, onFinish: () => { busy.value = false; }, onSuccess: done });
const stop = () => post(props.urls.cancel, stopping.value ? { all: true } : {}, () => { stopping.value = null; });
</script>

<template>
    <AppShell :title="t('Run :id', { id: run.id })" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Workflow run')" :title="t('Run :id', { id: run.id })">
                <Link class="cx-btn" :href="urls.workflows">{{ t('All runs') }}</Link>
            </PageHeader>
            <Notice />
            <p class="cx-actions">
                <Link class="cx-link" :href="urls.workflow"><strong>{{ run.workflow }}</strong></Link>
                <StatusBadge :status="runStatus(run.status)[1]" :label="t(runStatus(run.status)[0])" />
                <span v-if="run.dry" class="cx-status is-info"><Eye :size="13" aria-hidden="true" />{{ t('Dry-run') }}</span>
                <span v-if="run.depth > 0" class="cx-hint">{{ t('Chain depth :depth', { depth: run.depth }) }}</span>
            </p>

            <p v-if="run.error" class="cx-notice" :class="run.status === 'cancelled' ? 'is-warn' : 'is-fail'" role="alert"><CircleAlert :size="17" aria-hidden="true" /><span><strong>{{ run.status === 'cancelled' ? t('Run stopped') : t('This run failed') }}</strong><br>{{ run.error }}</span></p>
            <p v-else-if="run.status === 'awaiting_approval'" class="cx-notice is-warn" role="status"><CircleAlert :size="17" aria-hidden="true" />{{ t('This run waits for you before it changes anything.') }}</p>

            <section class="run-monitor" aria-labelledby="run-monitor-title">
                <div class="run-monitor-head">
                    <div><h2 id="run-monitor-title">{{ t('Execution overview') }}</h2><p class="cx-hint">{{ t('Recorded step states, not estimated progress') }}</p></div>
                    <div class="run-monitor-controls">
                        <span class="cx-hint" role="status">{{ open ? (paused ? t('Auto-refresh paused') : t('Auto-refresh every 5 seconds while visible')) : t('Run ended') }}</span>
                        <button v-if="open" type="button" class="cx-btn" @click="paused = !paused">{{ paused ? t('Resume refresh') : t('Pause refresh') }}</button>
                        <button type="button" class="cx-btn" :disabled="busy" @click="router.reload({ only: ['run', 'steps'] })">{{ t('Refresh') }}</button>
                    </div>
                </div>
                <div class="run-monitor-grid">
                    <div><span>{{ t('Completed or previewed') }}</span><strong>{{ counts.done }} / {{ counts.total }}</strong></div>
                    <div><span>{{ t('Failed') }}</span><strong>{{ counts.failed }}</strong></div>
                    <div><span>{{ t('In progress or waiting') }}</span><strong>{{ counts.pending }}</strong></div>
                    <div><span>{{ t('Not reached') }}</span><strong>{{ counts.notReached }}</strong></div>
                    <div><span>{{ t('Skipped') }}</span><strong>{{ counts.skipped }}</strong></div>
                    <div v-if="counts.other"><span>{{ t('Other states') }}</span><strong>{{ counts.other }}</strong></div>
                    <div><span>{{ t('Elapsed wall time') }}</span><strong>{{ durationText(duration) }}</strong></div>
                </div>
                <p v-if="run.observedAt" class="cx-hint">{{ t('Snapshot at :time', { time: dateTime(run.observedAt) }) }}</p>
            </section>
            <p v-if="actionError" class="cx-notice is-fail" role="alert">{{ actionError }}</p>
            <p v-if="!run.canManage && (run.status === 'awaiting_approval' || canRetry(run))" class="cx-hint">{{ t('Your role cannot approve or retry this workflow.') }}</p>
            <div v-if="open || retryable" class="cx-actions">
                <template v-if="run.status === 'awaiting_approval' && mayManage">
                    <button type="button" class="cx-btn is-primary" :disabled="busy" @click="post(urls.approve)"><CircleCheck :size="16" aria-hidden="true" /> {{ t('Approve') }}</button>
                    <button v-if="sweepAll" type="button" class="cx-btn" :disabled="busy" @click="post(urls.approve, { all: true })"><CheckCheck :size="16" aria-hidden="true" /> {{ t('Approve all :count', { count: run.sweepSize }) }}</button>
                </template>
                <button v-if="open" type="button" class="cx-btn" :disabled="busy" @click="stopping = false"><Ban :size="16" aria-hidden="true" /> {{ t('Stop') }}</button>
                <button v-if="open && run.sweep" type="button" class="cx-btn" :disabled="busy" @click="stopping = true"><Ban :size="16" aria-hidden="true" /> {{ t('Stop all') }}</button>
                <button v-if="retryable" type="button" class="cx-btn is-primary" :disabled="busy" @click="post(urls.retry)"><RotateCcw :size="16" aria-hidden="true" /> {{ t('Try again') }}</button>
            </div>

            <div class="cx-grid cx-grid-main">
                <Panel :title="t('Steps')" :icon="Zap">
                    <label class="run-step-filter"><span>{{ t('Filter steps') }}</span><select v-model="stepFilter">
                        <option value="all">{{ t('All steps') }}</option><option value="attention">{{ t('Failed or retrying') }}</option><option value="reached">{{ t('Reached steps') }}</option>
                    </select></label>
                    <p v-if="!visibleSteps.length" class="cx-hint" role="status">{{ t('No matching steps') }}</p>
                    <ol class="cx-timeline">
                        <li v-for="s in visibleSteps" :key="s.id" :class="{ 'is-dim': s.status === 'not_reached' }">
                            <span class="cx-step-dot" :class="`is-${stepStatus(s.status)[1]}`"><component :is="icons[s.status] ?? CircleDashed" :size="16" aria-hidden="true" /></span>
                            <div class="cx-step-head">
                                <strong>{{ t(s.label) }}</strong>
                                <StatusBadge :status="stepStatus(s.status)[1]" :label="t(stepStatus(s.status)[0])" />
                                <span v-if="s.destructive" class="cx-status is-warn">{{ t('Changes things') }}</span>
                                <span v-if="s.attempt > 0" class="cx-hint">{{ t('Attempt :count', { count: s.attempt }) }}</span>
                                <span v-if="s.branch" class="cx-chip">{{ t('Answer') }}: {{ s.branch === 'true' ? t('Yes') : t('No') }}</span>
                            </div>
                            <p v-if="s.summary" style="margin: 0">{{ s.summary }}</p>
                            <p v-if="s.error" class="cx-error" style="margin: 0">{{ s.error }}</p>
                            <p v-if="s.startedAt || s.nextAttemptAt" class="cx-hint" style="margin: 0">
                                <template v-if="s.startedAt"><time :datetime="s.startedAt" :title="dateTime(s.startedAt)">{{ t('Started :time', { time: when(s.startedAt) }) }}</time></template>
                                <template v-if="s.finishedAt"> · <time :datetime="s.finishedAt" :title="dateTime(s.finishedAt)">{{ t('finished :time', { time: when(s.finishedAt) }) }}</time></template>
                                <template v-if="elapsedSeconds(s.startedAt, s.finishedAt) !== null"> · {{ t('Recorded duration: :duration', { duration: durationText(elapsedSeconds(s.startedAt, s.finishedAt)) }) }}</template>
                                <template v-if="s.nextAttemptAt"> · <time :datetime="s.nextAttemptAt" :title="dateTime(s.nextAttemptAt)">{{ t('next try :time', { time: when(s.nextAttemptAt) }) }}</time></template>
                            </p>
                        </li>
                    </ol>
                </Panel>

                <div class="cx-grid" style="align-content: start">
                    <Panel :title="t('Facts')">
                        <dl class="cx-facts" style="grid-template-columns: 1fr 1fr">
                            <div><dt>{{ t('Started by') }}</dt><dd>{{ t(triggerLabel(run.trigger)) }}</dd></div>
                            <div><dt>{{ t('Subject') }}</dt><dd>{{ run.subject ?? '—' }}</dd></div>
                            <div><dt>{{ t('Version') }}</dt><dd>{{ run.version }}</dd></div>
                            <div><dt>{{ t('Created') }}</dt><dd :title="dateTime(run.createdAt)">{{ when(run.createdAt) }}</dd></div>
                            <div><dt>{{ t('Started') }}</dt><dd :title="dateTime(run.startedAt)">{{ when(run.startedAt) }}</dd></div>
                            <div><dt>{{ t('Finished') }}</dt><dd :title="dateTime(run.finishedAt)">{{ when(run.finishedAt) }}</dd></div>
                            <div v-if="run.resumeAt"><dt>{{ t('Next attempt') }}</dt><dd :title="dateTime(run.resumeAt)">{{ when(run.resumeAt) }}</dd></div>
                            <div v-if="run.approvedAt"><dt>{{ t('Approved') }}</dt><dd>{{ run.approvedBy ?? '—' }}, {{ when(run.approvedAt) }}</dd></div>
                        </dl>
                    </Panel>
                    <Panel v-if="run.context?.event" :title="t('What started it')">
                        <p style="margin: 0 0 .6rem"><strong>{{ t(run.context.event.label ?? run.context.event.action) }}</strong></p>
                        <dl v-if="rows.length" class="cx-facts" style="grid-template-columns: 1fr">
                            <div v-for="[k, v] in rows" :key="k"><dt>{{ k }}</dt><dd>{{ v }}</dd></div>
                        </dl>
                    </Panel>
                </div>
            </div>

            <ConfirmDialog :open="stopping !== null" danger :busy="busy" :title="stopping ? t('Stop all runs in this batch?') : t('Stop this run?')" :confirm-label="stopping ? t('Stop all') : t('Stop')" :cancel-label="t('Cancel')" @close="stopping = null" @confirm="stop">
                <p>{{ stopping ? t('Stops this run and the others started together with it. Nothing already done is undone.') : t('The run stops where it is. Nothing already done is undone.') }}</p>
            </ConfirmDialog>
        </div>
    </AppShell>
</template>

<style scoped>
.run-monitor { display:grid; gap:.85rem; padding:1rem; border:1px solid var(--cx-line); background:var(--cx-surface); border-radius:var(--cx-radius); min-width:0; }
.run-monitor-head, .run-monitor-controls { display:flex; flex-wrap:wrap; gap:.6rem; align-items:center; justify-content:space-between; }
.run-monitor h2 { margin:0; font-size:1.2rem; }
.run-monitor p { margin:0; }
.run-monitor-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,9rem),1fr)); gap:.65rem; }
.run-monitor-grid > div { display:grid; gap:.3rem; padding:.75rem; background:var(--cx-surface-2); border:1px solid var(--cx-line); border-radius:var(--cx-radius-sm); overflow-wrap:anywhere; }
.run-monitor-grid span { color:var(--cx-muted); font-size:.8rem; }
.run-monitor-grid strong { font-size:1.35rem; font-variant-numeric:tabular-nums; }
.run-step-filter { display:flex; flex-wrap:wrap; align-items:center; gap:.6rem; margin-bottom:1rem; }
.run-step-filter select, .run-monitor-controls button { min-height:44px; max-width:100%; }
.cx-timeline li { overflow-wrap:anywhere; }
</style>
