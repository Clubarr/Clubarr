<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import RequestSummaryCard from '../components/admin/RequestSummaryCard.vue';
import { dateTime, number } from '../support/format.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, detail: Object });
const page = usePage();
const retry = useForm({});
const observation = ref(null);
const loadingDownload = ref(false);
const downloadError = ref(false);
let downloadRequest;
const downloadLabels = { queued: 'Queued', downloading: 'Downloading', paused: 'Paused', completed: 'Download completed', failed: 'Failed', stalled: 'Stalled', importpending: 'Import pending', importfailed: 'Import failed', importing: 'Importing', warning: 'Warning', error: 'Error', unknown: 'Unknown' };
function clearDownload() {
    downloadRequest?.abort();
    downloadRequest = null;
    observation.value = null;
    loadingDownload.value = false;
    downloadError.value = false;
}
async function loadDownload() {
    if (!props.detail.downloadUrl || loadingDownload.value) return;
    clearDownload();
    const request = new AbortController();
    downloadRequest = request;
    loadingDownload.value = true;
    try {
        const response = await fetch(props.detail.downloadUrl, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: request.signal });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (downloadRequest === request) observation.value = data;
    } catch {
        if (downloadRequest === request) downloadError.value = true;
    } finally {
        if (downloadRequest === request) loadingDownload.value = false;
    }
}
watch(() => props.detail.downloadUrl, clearDownload);
onBeforeUnmount(clearDownload);
const policySources = { group: 'Group rules', override: 'Individual override', member: 'Saved member setting' };
const policyStates = { enabled: 'Enabled', not_allowed: 'Request permission off', inactive: 'Membership inactive', no_access: 'No active media access', no_destination: 'No request destination', quota_exhausted: 'Quota exhausted' };
const quotaValue = value => value === null ? 'Unlimited' : number(value);
const accessValue = value => value ? 'Allowed' : 'Not allowed';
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
            <p class="cx-hint">Stored Clubarr data is shown below. Live download evidence is loaded only on demand.</p>
            <Panel title="Download observation" description="Read-only evidence from the configured Arr queue; download completion is not import or playback confirmation.">
                <p v-if="!detail.downloadUrl" class="cx-hint">Download evidence is unavailable for this request source or destination.</p>
                <template v-else>
                    <button class="cx-btn" type="button" :disabled="loadingDownload" @click="loadDownload">{{ loadingDownload ? 'Checking…' : observation ? 'Refresh download evidence' : 'Check download evidence' }}</button>
                    <p v-if="downloadError" role="alert">Download evidence is unavailable. Try again.</p>
                    <div v-if="observation" class="rm-download" aria-live="polite">
                        <p class="cx-hint">Observed {{ dateTime(observation.observedAt) }}. {{ observation.scope === 'series' ? 'Series-wide evidence; not limited to this request’s episodes.' : 'Movie-level evidence.' }}</p>
                        <p v-if="observation.state === 'not_observed'">No matching download observed. This does not establish completion or failure.</p>
                        <ul v-else class="rm-facts">
                            <li v-for="(item, index) in observation.items" :key="index">
                                <strong>{{ downloadLabels[item.status] || 'Unknown' }}</strong>
                                <template v-if="item.percent !== null">
                                    <progress :value="item.percent" max="100" :aria-label="'Observed download bytes: ' + item.percent + '%'" />
                                    <span>{{ item.percent }}%</span>
                                </template>
                                <span v-else class="cx-hint">Byte progress unavailable</span>
                            </li>
                        </ul>
                        <p v-if="observation.more" class="cx-hint">Queue evidence is incomplete; at most 100 records were inspected.</p>
                    </div>
                </template>
            </Panel>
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
            <Panel v-if="detail.policy" title="Current member request policy" description="Current saved member settings, not the historical rules used at submission.">
                <dl class="rm-facts">
                    <div><dt>Request eligibility</dt><dd>{{ policyStates[detail.policy.state] || 'Unknown' }}</dd></div>
                    <div><dt>Current provider</dt><dd>{{ detail.policy.provider === 'seerr' ? 'Seerr' : 'Radarr / Sonarr' }} · {{ detail.policy.configured ? 'Configured' : 'Not configured' }}</dd></div>
                    <div><dt>Request permission</dt><dd>{{ accessValue(detail.policy.access.value) }} · {{ policySources[detail.policy.access.source] }}</dd></div>
                    <div v-if="detail.policy.access.groups.length"><dt>Group permission default</dt><dd>{{ accessValue(detail.policy.access.groupDefault) }} · {{ detail.policy.access.groups.join(', ') }}</dd></div>
                    <div><dt>Weekly quota</dt><dd>{{ quotaValue(detail.policy.quota.value) }} · {{ policySources[detail.policy.quota.source] }}</dd></div>
                    <div v-if="detail.policy.quota.groups.length"><dt>Group quota default</dt><dd>{{ quotaValue(detail.policy.quota.groupDefault) }} · {{ detail.policy.quota.groups.join(', ') }}</dd></div>
                    <div><dt>Remaining quota (rolling 7 days)</dt><dd>{{ quotaValue(detail.policy.remaining) }}</dd></div>
                </dl>
                <p v-if="detail.policy.provider === 'seerr'" class="cx-hint">Seerr controls external approval. Its approval rules and live status are not verified here.</p>
                <p v-if="detail.policy.access.source === 'group' && detail.policy.access.value !== detail.policy.access.groupDefault || detail.policy.quota.source === 'group' && detail.policy.quota.value !== detail.policy.quota.groupDefault" class="cx-hint">Saved settings differ from current group defaults. Review the member settings before changing access.</p>
                <template #footer><Link :href="detail.policy.memberUrl" class="cx-btn">View member request settings</Link></template>
            </Panel>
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
.rm-download { display: grid; gap: .6rem; margin-top: .75rem; }
.rm-download li { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 8rem) auto; gap: .5rem; align-items: center; }
.rm-download progress { width: 100%; accent-color: var(--cx-accent); }
</style>
