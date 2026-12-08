<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import RequestSummaryCard from '../components/admin/RequestSummaryCard.vue';
import { dateTime, number } from '../support/format.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, detail: Object });
const page = usePage();
const retry = useForm({});
const auditLabels = { 'request.queued': 'Request queued', 'request.quota_returned': 'Quota returned', 'request.retry_scheduled': 'Retry scheduled' };
const episodes = values => values === null ? 'Not recorded' : values.length ? values.join(', ') : 'None recorded';
function scheduleRetry() {
    if (props.detail.retryUrl && !retry.processing) retry.post(props.detail.retryUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Request Manager" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Requests" title="Request Manager" description="Review recorded evidence and manage an individual request.">
            <Link :href="detail.backUrl" class="cx-btn">Back to Request Control Center</Link>
        </PageHeader>
        <div class="rm-layout">
            <RequestSummaryCard :entry="{ ...detail.summary, detailUrl: null }" />
            <p class="cx-hint">Stored Clubarr data only. No live provider check is performed on this page.</p>
            <div class="rm-grid">
                <Panel title="Lifecycle evidence" description="Only recorded dates are shown; scheduled dates are not completed events.">
                    <dl class="rm-facts">
                        <div><dt>Request recorded</dt><dd>{{ dateTime(detail.summary.createdAt) }}</dd></div>
                        <div v-if="detail.summary.source === 'seerr'"><dt>External status</dt><dd>Sent to Seerr; approval, import and playback are not verified here.</dd></div>
                        <template v-else>
                            <div><dt>Playback confirmed</dt><dd>{{ detail.readyAt ? dateTime(detail.readyAt) : 'Not recorded' }}</dd></div>
                            <div><dt>Deadline</dt><dd>{{ detail.deadline ? dateTime(detail.deadline) : 'Not recorded' }}</dd></div>
                            <div><dt>Next scheduled check</dt><dd>{{ detail.nextCheck ? dateTime(detail.nextCheck) : 'Not scheduled' }}</dd></div>
                        </template>
                    </dl>
                    <p class="cx-hint">A recorded playback confirmation does not guarantee current access or availability.</p>
                </Panel>
                <Panel title="Quota and fulfillment" description="Recorded request units, not the member's remaining weekly quota.">
                    <dl class="rm-facts">
                        <div><dt>Recorded units</dt><dd>{{ number(detail.summary.cost) }}</dd></div>
                        <div><dt>Fulfilled units</dt><dd>{{ detail.fulfilled === null ? 'Not tracked here' : number(detail.fulfilled) }}</dd></div>
                        <div><dt>Refunded units</dt><dd>{{ number(detail.summary.refunded) }}</dd></div>
                        <div><dt>Net used units</dt><dd>{{ number(Math.max(0, detail.summary.cost - detail.summary.refunded)) }}</dd></div>
                    </dl>
                    <p v-if="detail.summary.origin === 'wish'" class="cx-hint">Community wishes are separate from member request quota.</p>
                </Panel>
                <Panel v-if="detail.summary.type === 'tv' && detail.summary.source !== 'seerr'" title="Episode evidence">
                    <dl class="rm-facts">
                        <div><dt>Requested</dt><dd>{{ episodes(detail.requestedEpisodes) }}</dd></div>
                        <div><dt>Imported</dt><dd>{{ episodes(detail.importedEpisodes) }}</dd></div>
                        <div><dt>Playback confirmed</dt><dd>{{ episodes(detail.playableEpisodes) }}</dd></div>
                    </dl>
                </Panel>
                <Panel title="Troubleshooting" description="Retry schedules an existing check, rather than submitting a new request.">
                    <p v-if="page.flash?.notice" role="status">{{ page.flash.notice }}</p>
                    <p v-if="detail.error" role="status">{{ detail.error }}</p>
                    <p v-else class="cx-hint">No local request error recorded.</p>
                    <button v-if="detail.retryUrl" type="button" class="cx-btn is-primary" :disabled="retry.processing" @click="scheduleRetry">Schedule retry</button>
                    <p v-else class="cx-hint">Retry is not available for this request.</p>
                </Panel>
            </div>
            <Panel v-if="detail.audit !== null" title="Recent recorded actions" description="Up to 30 matching audit events; not a complete status history.">
                <ol v-if="detail.audit.length" class="rm-events">
                    <li v-for="(event, index) in detail.audit" :key="index"><strong>{{ auditLabels[event.action] }}</strong><span>{{ dateTime(event.at) }}</span></li>
                </ol>
                <p v-else class="cx-hint">No matching audit actions recorded.</p>
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped>
.rm-layout, .rm-grid { display: grid; gap: .75rem; min-width: 0; }
.rm-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.rm-facts, .rm-events { display: grid; gap: .65rem; margin: 0; padding: 0; }
.rm-facts > div, .rm-events > li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .35rem .75rem; overflow-wrap: anywhere; }
.rm-facts dt, .rm-events span { color: var(--cx-muted); }
.rm-facts dd { margin: 0; min-width: 0; font-weight: 600; }
@media (max-width: 700px) { .rm-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
