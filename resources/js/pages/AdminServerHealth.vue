<script setup>
import { serverHealthChartHeight } from '../../theme/geometry.js';
import { router } from '@inertiajs/vue3';
import { CircleAlert, History, Info, Plug, Server } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import SeriesChart from '../components/analytics/SeriesChart.vue';
import { dateTime, duration, relative } from '../support/format.js';
import { mark, t } from '../support/i18n.js';
import { searchObserved } from '../support/insightsV2.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, health: Object, clearChangesUrl: String });
const clearing = ref(false);
const confirmClear = ref(false);
function clearChanges() {
    if (!props.clearChangesUrl || clearing.value) return;
    router.post(props.clearChangesUrl, { confirm: true }, { preserveScroll: true, onStart: () => { clearing.value = true; }, onSuccess: () => { confirmClear.value = false; }, onFinish: () => { clearing.value = false; } });
}
const STATUS = { ok: [mark('Answering'), 'ok'], fail: [mark('Not answering'), 'fail'], off: [mark('Off'), 'off'], unknown: [mark('Not checked yet'), 'off'], stale: [mark('Outdated observation'), 'warn'] };
const COLLECTION = { ok: mark('Collecting'), failed: mark('Failing'), unsupported: mark('Not available'), stale: mark('Outdated observation'), unknown: mark('Awaiting observation'), disabled: mark('Disabled') };
const names = computed(() => Object.fromEntries(props.health.servers.map(s => [s.id, s.name])));
const pct = v => (v === null || v === undefined ? '—' : `${new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 }).format(v)}%`);
const ms = v => (v === null || v === undefined ? '—' : duration(v));
const unix = ts => (ts ? new Date(ts * 1000).toISOString() : null);
const marks = latency => Object.fromEntries(latency.flatMap((p, i) => (p.up ? [] : [[i, 'fail']])));
const hasDown = latency => latency.some(p => !p.up);
const search = ref('');
const status = ref('');
const visibleServers = computed(() => searchObserved(props.health.servers, search.value, status.value));
</script>

<template>
    <AppShell :title="t('Server health')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Server health')" :description="t('Whether your media servers answer, how fast, and what went wrong. Checked every 5 minutes.')" />
            <AnalyticsNav :urls="urls" :current="current" />
            <p class="cx-notice is-info" role="note"><Info data-icon-role="feedback" aria-hidden="true" />{{ t('CPU, memory and GPU are not shown: none of your integrations reports them.') }}</p>

            <form v-if="health.servers.length" class="cx-filters" role="search" @submit.prevent>
                <input v-model="search" type="search" maxlength="100" :aria-label="t('Search servers')" :placeholder="t('Search servers')">
                <select v-model="status" :aria-label="t('Status')"><option value="">{{ t('All statuses') }}</option><option v-for="(item, key) in STATUS" :key="key" :value="key">{{ t(item[0]) }}</option></select>
                <button v-if="search || status" type="button" class="cx-btn" @click="search = ''; status = ''">{{ t('Clear filters') }}</button>
            </form>
            <EmptyState v-if="!health.servers.length" :icon="Server" :title="t('No media servers')" :text="t('Add a media server to see its health here.')" />
            <EmptyState v-else-if="!visibleServers.length" :icon="Server" :title="t('No matching servers')" />
            <div v-else class="cx-grid cx-grid-2">
                <Panel v-for="s in visibleServers" :key="s.id" :title="s.name" :description="s.type" :icon="Server" class="ca-server-card">
                    <template #actions><StatusBadge :status="STATUS[s.status]?.[1] ?? 'off'" :label="t(STATUS[s.status]?.[0] ?? 'Off')" /></template>
                    <dl class="ca-facts server-health-facts">
                        <div class="ca-fact"><dt>{{ t('Version') }}</dt><dd>{{ s.version ?? '—' }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Response time now') }}</dt><dd>{{ ms(s.responseMs) }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Response time, 24 h average') }}</dt><dd>{{ ms(s.avgResponseMs) }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Uptime 24 h') }}</dt><dd>{{ pct(s.uptime['24h']) }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Uptime 7 days') }}</dt><dd>{{ pct(s.uptime['7d']) }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Uptime 30 days') }}</dt><dd>{{ pct(s.uptime['30d']) }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Last check') }}</dt><dd :title="dateTime(s.checkedAt)">{{ s.checkedAt ? relative(s.checkedAt) : t('Never') }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Last sync') }}</dt><dd :title="dateTime(s.syncedAt)">{{ s.syncedAt ? relative(s.syncedAt) : t('Never') }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Live sessions') }}</dt><dd>{{ s.sessions === null ? t('Not available') : s.sessions }}</dd></div>
                        <div class="ca-fact"><dt>{{ t('Statistics collection') }}</dt><dd>{{ s.collection ? t(COLLECTION[s.collection] ?? 'Unknown') : t('Not available') }}</dd></div>
                    </dl>
                    <p v-if="s.error" class="cx-notice is-fail" role="status"><CircleAlert data-icon-role="feedback" aria-hidden="true" />{{ t('Last error: :error', { error: s.error }) }}</p>
                    <template v-if="s.latency.length">
                        <SeriesChart :label="t('Response time over 7 days for :name', { name: s.name })" :labels="s.latency.map(p => p.label)" unit=" ms" :height="serverHealthChartHeight"
                            :series="[{ name: t('Response time (ms)'), data: s.latency.map(p => p.ms), area: true, marks: marks(s.latency) }]" />
                        <p v-if="hasDown(s.latency)" class="cx-hint">{{ t('Red points are hours when the server did not answer.') }}</p>
                    </template>
                    <p v-else class="cx-hint">{{ t('No response times yet.') }}</p>
                    <template v-if="s.errors.length">
                        <h3 class="cx-hint server-health-heading">{{ t('Recent errors') }}</h3>
                        <ul class="cx-list server-health-errors">
                            <li v-for="(e, i) in s.errors" :key="i"><div class="cx-list-main"><span>{{ e.error ?? t('No answer') }}</span></div><span class="cx-list-aside" :title="dateTime(e.at)">{{ relative(e.at) }}</span></li>
                        </ul>
                    </template>
                </Panel>
            </div>

            <div class="cx-grid cx-grid-2">
                <Panel :title="t('Status changes')" :icon="History" flush>
                    <template v-if="clearChangesUrl && health.changes.length" #actions><button type="button" class="cx-btn" :disabled="clearing" @click="confirmClear = true">{{ t('Clear status history') }}</button></template>
                    <ul v-if="health.changes.length" class="cx-list">
                        <li v-for="(c, i) in health.changes" :key="i">
                            <StatusBadge :status="c.up ? 'ok' : 'fail'" :label="c.up ? t('Back up') : t('Went down')" />
                            <div class="cx-list-main"><strong>{{ names[c.server] ?? t('Unknown server') }}</strong><span v-if="c.error">{{ c.error }}</span></div>
                            <span class="cx-list-aside" :title="dateTime(c.at)">{{ relative(c.at) }}</span>
                        </li>
                    </ul>
                    <EmptyState v-else :icon="History" :title="t('No status changes')" :text="t('A server going down or coming back is listed here.')" />
                </Panel>
                <Panel :title="t('Integrations')" :icon="Plug" flush>
                    <div v-if="health.integrations.length" class="cx-table-wrap">
                        <table>
                            <thead><tr><th scope="col">{{ t('Name') }}</th><th scope="col">{{ t('Host') }}</th><th scope="col">{{ t('Status') }}</th><th scope="col">{{ t('Last success') }}</th><th scope="col">{{ t('Last failure') }}</th><th scope="col">{{ t('Last error') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="(i, n) in health.integrations" :key="n">
                                    <th scope="row" class="server-health-name">{{ i.name }}</th>
                                    <td class="cx-mono">{{ i.host }}</td>
                                    <td><StatusBadge :status="i.status" :label="i.status === 'ok' ? t('Working') : t('Failing')" /></td>
                                    <td :title="dateTime(unix(i.last_success_at))">{{ i.last_success_at ? relative(unix(i.last_success_at)) : '—' }}</td>
                                    <td :title="dateTime(unix(i.last_failure_at))">{{ i.last_failure_at ? relative(unix(i.last_failure_at)) : '—' }}</td>
                                    <td class="cx-hint">{{ i.last_error ?? '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <EmptyState v-else :icon="Plug" :title="t('No integration calls seen yet')" />
                </Panel>
            </div>
        </div>
        <ConfirmDialog :open="confirmClear" :title="t('Clear status history?')" :confirm-label="t('Clear status history')" :cancel-label="t('Cancel')" :busy="clearing" @close="confirmClear = false" @confirm="clearChanges">
            <p>{{ t('Hide all previous status changes from this view. The audit log, uptime measurements and current status are kept.') }}</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminServerHealth.css"></style>
