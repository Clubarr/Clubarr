<script setup>
import { Link, router, usePoll } from '@inertiajs/vue3';
import { Ban, CheckCheck, CircleAlert, CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Eye, LoaderCircle, RotateCcw, Zap } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { canRetry, isOpen, metaRows, runStatus, stepStatus, triggerLabel, when } from '../support/automation.js';
import { dateTime } from '../support/format.js';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, run: Object, steps: Array });

const icons = { succeeded: CircleCheck, failed: CircleX, retrying: RotateCcw, waiting: Clock, preview: Eye, running: LoaderCircle, skipped: CircleMinus, not_reached: CircleDashed };
const open = computed(() => isOpen(props.run.status));
const sweepAll = computed(() => props.run.sweep && props.run.sweepSize > 1);
const rows = computed(() => metaRows(props.run.context?.event?.meta));

// Refresh every 5 s while the run is not finished.
const polling = usePoll(5000, { only: ['run', 'steps'] }, { autoStart: false });
watch(open, active => (active ? polling.start() : polling.stop()), { immediate: true });

const busy = ref(false);
const stopping = ref(null); // false: this run, true: the whole sweep
const post = (url, data = {}, done) => router.post(url, data, { preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; }, onSuccess: done });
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

            <p v-if="run.error" class="cx-notice is-fail" role="alert"><CircleAlert :size="17" aria-hidden="true" /><span><strong>{{ t('This run failed') }}</strong><br>{{ run.error }}</span></p>
            <p v-else-if="run.status === 'awaiting_approval'" class="cx-notice is-warn" role="status"><CircleAlert :size="17" aria-hidden="true" />{{ t('This run waits for you before it changes anything.') }}</p>

            <div v-if="run.status === 'awaiting_approval' || open || canRetry(run)" class="cx-actions">
                <template v-if="run.status === 'awaiting_approval'">
                    <button type="button" class="cx-btn is-primary" :disabled="busy" @click="post(urls.approve)"><CircleCheck :size="16" aria-hidden="true" /> {{ t('Approve') }}</button>
                    <button v-if="sweepAll" type="button" class="cx-btn" :disabled="busy" @click="post(urls.approve, { all: true })"><CheckCheck :size="16" aria-hidden="true" /> {{ t('Approve all :count', { count: run.sweepSize }) }}</button>
                </template>
                <button v-if="open" type="button" class="cx-btn" :disabled="busy" @click="stopping = false"><Ban :size="16" aria-hidden="true" /> {{ t('Stop') }}</button>
                <button v-if="open && run.sweep" type="button" class="cx-btn" :disabled="busy" @click="stopping = true"><Ban :size="16" aria-hidden="true" /> {{ t('Stop all') }}</button>
                <button v-if="canRetry(run)" type="button" class="cx-btn is-primary" :disabled="busy" @click="post(urls.retry)"><RotateCcw :size="16" aria-hidden="true" /> {{ t('Try again') }}</button>
            </div>

            <div class="cx-grid cx-grid-main">
                <Panel :title="t('Steps')" :icon="Zap">
                    <ol class="cx-timeline">
                        <li v-for="s in steps" :key="s.id" :class="{ 'is-dim': s.status === 'not_reached' }">
                            <span class="cx-step-dot" :class="`is-${stepStatus(s.status)[1]}`"><component :is="icons[s.status] ?? CircleDashed" :size="16" aria-hidden="true" /></span>
                            <div class="cx-step-head">
                                <strong>{{ t(s.label) }}</strong>
                                <StatusBadge :status="stepStatus(s.status)[1]" :label="t(stepStatus(s.status)[0])" />
                                <span v-if="s.destructive" class="cx-status is-warn">{{ t('Changes things') }}</span>
                                <span v-if="s.attempt > 1" class="cx-hint">{{ t('Attempt :count', { count: s.attempt }) }}</span>
                                <span v-if="s.branch" class="cx-chip">{{ t('Answer') }}: {{ s.branch === 'true' ? t('Yes') : t('No') }}</span>
                            </div>
                            <p v-if="s.summary" style="margin: 0">{{ s.summary }}</p>
                            <p v-if="s.error" class="cx-error" style="margin: 0">{{ s.error }}</p>
                            <p v-if="s.startedAt || s.nextAttemptAt" class="cx-hint" style="margin: 0">
                                <template v-if="s.startedAt"><time :datetime="s.startedAt" :title="dateTime(s.startedAt)">{{ t('Started :time', { time: when(s.startedAt) }) }}</time></template>
                                <template v-if="s.finishedAt"> · <time :datetime="s.finishedAt" :title="dateTime(s.finishedAt)">{{ t('finished :time', { time: when(s.finishedAt) }) }}</time></template>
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
                            <div><dt>{{ t('Started') }}</dt><dd :title="dateTime(run.createdAt)">{{ when(run.createdAt) }}</dd></div>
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
