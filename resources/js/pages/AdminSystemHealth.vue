<script setup>
import { Deferred, Link, router } from '@inertiajs/vue3';
import { Activity, CalendarClock, Database, DatabaseBackup, FileJson, HardDrive, ListTodo, Plug, RefreshCw, Server, Tag } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Meter from '../components/admin/Meter.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Skeleton from '../components/admin/Skeleton.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { bytes, dateTime, number, relative, seconds, statusLabel } from '../support/format.js';
import { t } from '../support/i18n.js';
import { diagnosticSummary, filterHealth, healthCounts } from '../support/systemMaintenanceV2.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, snapshot: Object, jsonUrl: String, forgetIntegrationUrl: String, releasesUrl: String, php: String, environment: Object });
const c = computed(() => props.snapshot?.components ?? {});
const counts = computed(() => healthCounts(c.value));
const search = ref('');
const healthStatus = ref('');
const servers = computed(() => filterHealth(c.value.media_servers?.servers, search.value, healthStatus.value));
const integrations = computed(() => filterHealth(c.value.integrations?.services, search.value, healthStatus.value));
function downloadSummary() {
    if (!props.snapshot) return;
    const url = URL.createObjectURL(new Blob([JSON.stringify(diagnosticSummary(props.snapshot), null, 2)], { type: 'application/json' }));
    const link = document.createElement('a');
    link.href = url; link.download = 'clubarr-health-summary.json'; link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
const refreshing = ref(false);
const selected = ref(null);
const removing = ref(false);
function forgetIntegration() {
    if (!selected.value || !props.forgetIntegrationUrl || removing.value) return;
    router.post(props.forgetIntegrationUrl, { name: selected.value.name, host: selected.value.host, endpoint: selected.value.endpoint, confirm: true }, {
        preserveScroll: true, onStart: () => { removing.value = true; }, onSuccess: () => { selected.value = null; refresh(); },
        onFinish: () => { removing.value = false; },
    });
}
const overall = { ok: 'Everything is running.', warn: 'Clubarr runs, but something needs a look.', fail: 'Something important is not working.' };
const scheduleLabels = { off: 'Off', '6h': 'Every 6 hours', '12h': 'Every 12 hours', daily: 'Daily', weekly: 'Weekly' };

function refresh() {
    if (refreshing.value) return;
    router.reload({ only: ['snapshot'], onStart: () => { refreshing.value = true; }, onFinish: () => { refreshing.value = false; } });
}
</script>

<template>
    <AppShell title="System health" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="System" title="System health" description="The database, queue workers, scheduler, backups, media servers and outside services in one place.">
            <a class="cx-btn" :href="jsonUrl" target="_blank" rel="noopener"><FileJson data-icon-role="action" /> JSON</a>
            <button type="button" class="cx-btn is-primary" :disabled="refreshing" @click="refresh"><RefreshCw data-icon-role="action" /> {{ refreshing ? 'Checking…' : 'Check again' }}</button>
        </PageHeader>

        <Deferred data="snapshot">
            <template #fallback>
                <div class="cx-grid cx-grid-3"><div v-for="n in 6" :key="n" class="cx-panel"><Skeleton :lines="4" label="Checking the system" /></div></div>
            </template>
            <div class="cx-notice" :class="`is-${snapshot.status}`" role="status">
                <StatusBadge :status="snapshot.status" />
                <div><strong>{{ overall[snapshot.status] ?? statusLabel(snapshot.status) }}</strong>
                    <div class="cx-hint">Checked {{ dateTime(snapshot.checked_at) }} · health schema {{ snapshot.schema }}</div></div>
            </div>

            <div class="cx-stats">
                <div v-for="[key, label] in [['ok', t('Healthy')], ['warn', t('Warning')], ['fail', t('Failed')], ['off', t('Off')], ['unknown', t('Unknown')]]" :key="key" class="cx-stat"><span class="cx-stat-label">{{ label }}</span><strong class="cx-stat-value">{{ counts[key] }}</strong></div>
            </div>
            <div class="cx-actions"><button type="button" class="cx-btn" @click="downloadSummary"><FileJson data-icon-role="action" /> {{ t('Download limited health summary') }}</button><span class="cx-hint">{{ t('Summary excludes service addresses, file paths and error messages.') }}</span></div>
            <div class="cx-grid cx-grid-3">
                <Panel title="Version" :icon="Tag">
                    <dl class="cx-dl">
                        <dt>Installed</dt><dd>{{ snapshot.update.current }}</dd>
                        <dt>Newest</dt>
                        <dd>
                            <template v-if="!snapshot.update.checking">Update check is off</template>
                            <template v-else-if="snapshot.update.latest">{{ snapshot.update.latest }}</template>
                            <template v-else>Not checked yet</template>
                        </dd>
                        <dt>Status</dt>
                        <dd><StatusBadge v-if="snapshot.update.checking && snapshot.update.available" status="info" label="Update available" /><StatusBadge v-else-if="snapshot.update.checking && snapshot.update.latest" status="ok" :label="t('No newer cached version')" /><span v-else>—</span></dd>
                        <dt>PHP</dt><dd>{{ php }}</dd>
                    </dl>
                    <template #footer><a class="cx-link" :href="snapshot.update.url ?? releasesUrl" target="_blank" rel="noopener">Release notes</a></template>
                </Panel>

                <Panel title="Database" :icon="Database">
                    <template #actions><StatusBadge :status="c.database?.status" /></template>
                    <p v-if="c.database?.error" class="cx-error">Could not be checked ({{ c.database.error }}).</p>
                    <dl v-else class="cx-dl">
                        <dt>Driver</dt><dd>{{ c.database.driver }}</dd>
                        <dt>Response</dt><dd>{{ c.database.latency_ms }} ms</dd>
                        <template v-if="c.database.journal_mode">
                            <dt>Journal</dt><dd>{{ c.database.journal_mode.toUpperCase() }}<span v-if="c.database.journal_mode !== 'wal'" class="cx-error"> (WAL expected)</span></dd>
                            <dt>Size</dt><dd>{{ bytes(c.database.size_bytes) }}</dd>
                            <dt>WAL file</dt><dd>{{ bytes(c.database.wal_bytes) }}</dd>
                        </template>
                        <dt>Migrations</dt><dd>{{ c.database.migrations_pending ? `${c.database.migrations_pending} waiting` : 'All ran' }}</dd>
                    </dl>
                </Panel>

                <Panel title="Disk space" :icon="HardDrive">
                    <template #actions><StatusBadge :status="c.disk?.status" /></template>
                    <p v-if="c.disk?.error" class="cx-error">Could not be checked ({{ c.disk.error }}).</p>
                    <p v-else-if="c.disk?.status === 'off'" class="cx-hint">The free space can not be read here.</p>
                    <template v-else>
                        <p class="health-disk-summary"><strong>{{ bytes(c.disk.free_bytes) }}</strong> free of {{ bytes(c.disk.total_bytes) }}</p>
                        <Meter :value="c.disk.used_percent" :warn="90" :fail="98" :label="`${c.disk.used_percent}% used`" />
                        <dl class="cx-dl health-disk-details">
                            <dt>Used</dt><dd>{{ c.disk.used_percent }}%</dd>
                            <dt>Backups</dt><dd>{{ bytes(c.disk.backups_bytes) }}</dd>
                        </dl>
                    </template>
                </Panel>

                <Panel title="Queue workers" :icon="ListTodo" flush>
                    <template #actions><StatusBadge :status="c.queue?.status" /></template>
                    <p v-if="c.queue?.error" class="cx-panel-body cx-error">Could not be checked ({{ c.queue.error }}).</p>
                    <p v-else-if="c.queue?.status === 'off'" class="cx-panel-body cx-hint">Jobs run right away with the "{{ c.queue.connection }}" connection; there are no workers to watch.</p>
                    <template v-else>
                        <ul class="cx-list">
                            <li v-for="worker in c.queue.workers" :key="worker.queues.join()">
                                <div class="cx-list-main"><strong>{{ worker.queues.join(', ') }}</strong><span>Last seen {{ relative(worker.last_seen_at) }}</span></div>
                                <StatusBadge :status="worker.running ? 'ok' : 'fail'" :label="worker.running ? 'Running' : 'Stopped'" />
                            </li>
                        </ul>
                        <dl class="cx-dl cx-panel-body health-panel-details">
                            <dt>Waiting</dt><dd>{{ Object.entries(c.queue.pending).map(([q, n]) => `${q} ${number(n)}`).join(' · ') }}</dd>
                            <dt>{{ t('Delayed jobs') }}</dt><dd>{{ Object.entries(c.queue.delayed ?? {}).map(([q, n]) => `${q} ${number(n)}`).join(' · ') || '—' }}</dd>
                            <dt>Oldest wait</dt><dd>{{ seconds(c.queue.oldest_waiting_seconds) }}</dd>
                            <dt>Failed</dt><dd>{{ number(c.queue.failed_last_24h) }} in 24 h · {{ number(c.queue.failed_total) }} kept</dd>
                        </dl>
                    </template>
                    <template v-if="urls.jobs" #footer><Link class="cx-link" :href="urls.jobs">Open jobs &amp; queues</Link></template>
                </Panel>

                <Panel title="Scheduler" :icon="CalendarClock">
                    <template #actions><StatusBadge :status="c.scheduler?.initializing ? 'info' : c.scheduler?.status" :label="c.scheduler?.initializing ? t('Initializing') : undefined" /></template>
                    <p v-if="c.scheduler?.error" class="cx-error">Could not be checked ({{ c.scheduler.error }}).</p>
                    <dl v-else class="cx-dl">
                        <dt>Last run</dt><dd>{{ c.scheduler.last_run_at ? relative(c.scheduler.last_run_at) : 'Never seen' }}</dd>
                        <dt>At</dt><dd>{{ dateTime(c.scheduler.last_run_at) }}</dd>
                    </dl>
                    <p v-if="c.scheduler?.status === 'fail'" class="cx-hint health-scheduler-hint">Reminders, syncs and backups wait until the scheduler runs again. In the Docker image it starts by itself; restart the container if it stays red.</p>
                </Panel>

                <Panel title="Backups" :icon="DatabaseBackup">
                    <template #actions><StatusBadge :status="c.backups?.awaiting_first ? 'info' : c.backups?.status" :label="c.backups?.awaiting_first ? t('Awaiting first backup') : undefined" /></template>
                    <p v-if="c.backups?.error" class="cx-error">Could not be checked ({{ c.backups.error }}).</p>
                    <p v-else-if="c.backups?.awaiting_first" class="cx-hint">{{ t('The first scheduled backup is not overdue.') }}</p>
                    <p v-else-if="c.backups?.schedule === 'off'" class="cx-hint">{{ t('Scheduled backups are off') }}. {{ t('Make manual backups regularly or enable a schedule.') }}</p>
                    <p v-else-if="c.backups?.status === 'off'" class="cx-hint">Not SQLite: back up the database with its own tools.</p>
                    <dl v-else class="cx-dl">
                        <dt>Newest</dt><dd>{{ c.backups.newest_at ? relative(c.backups.newest_at) : 'None yet' }}</dd>
                        <dt>Copies</dt><dd>{{ number(c.backups.count) }} · {{ bytes(c.backups.total_bytes) }}</dd>
                        <dt>Schedule</dt><dd>{{ scheduleLabels[c.backups.schedule] ?? c.backups.schedule }}, keeps {{ c.backups.keep }}</dd>
                        <dt>Second folder</dt><dd>{{ c.backups.mirror === 'off' ? 'Off' : c.backups.mirror === 'pending' ? 'Waiting for the next backup' : c.backups.mirror }}</dd>
                    </dl>
                    <template v-if="urls.backups" #footer><Link class="cx-link" :href="urls.backups">Open backups</Link></template>
                </Panel>
            </div>

            <form class="cx-filters" role="search" @submit.prevent>
                <input v-model="search" type="search" maxlength="100" :aria-label="t('Search health services')" :placeholder="t('Search health services')">
                <select v-model="healthStatus" :aria-label="t('Status')"><option value="">{{ t('All statuses') }}</option><option value="ok">{{ t('Healthy') }}</option><option value="warn">{{ t('Warning') }}</option><option value="fail">{{ t('Failed') }}</option><option value="off">{{ t('Off') }}</option></select>
                <button type="button" class="cx-btn" @click="search = ''; healthStatus = ''">{{ t('Clear filters') }}</button>
            </form>
            <div class="cx-grid cx-grid-2">
                <Panel title="Media servers" :icon="Server" flush>
                    <template #actions><StatusBadge :status="c.media_servers?.status" /></template>
                    <ul v-if="servers.length" class="cx-list">
                        <li v-for="server in servers" :key="server.id">
                            <div class="cx-list-main">
                                <strong>{{ server.name }}</strong>
                                <span>Checked {{ relative(server.last_checked_at) }} · synced {{ relative(server.last_synced_at) }}</span>
                                <small v-if="server.last_error" class="cx-error">{{ server.last_error }}</small>
                            </div>
                            <StatusBadge :status="server.status" />
                        </li>
                    </ul>
                    <EmptyState v-else :icon="Server" :title="c.media_servers?.servers?.length ? t('No matching servers') : t('No media servers')" />
                </Panel>
                <Panel title="Outside services" :icon="Plug" description="Seen through Clubarr's own calls" flush>
                    <template #actions><StatusBadge :status="c.integrations?.status" /></template>
                    <ul v-if="integrations.length" class="cx-list">
                        <li v-for="service in integrations" :key="`${service.name}-${service.endpoint ?? service.host}`">
                            <div class="cx-list-main">
                                <strong>{{ service.name }}</strong>
                                <span>{{ service.endpoint ?? service.host }} · {{ service.status === 'fail' ? 'Last failure' : 'Last success' }} {{ relative(service.status === 'fail' ? service.last_failure_at : service.last_success_at) }}</span>
                                <small v-if="service.status === 'fail' && service.last_success_at">Last success {{ relative(service.last_success_at) }}</small>
                                <small v-if="service.status === 'fail'" class="cx-error">{{ service.last_error ?? (service.last_status != null ? `HTTP ${service.last_status}` : 'Connection failed') }}</small>
                            </div>
                            <StatusBadge :status="service.status" />
                            <button v-if="forgetIntegrationUrl" type="button" class="cx-btn" :disabled="removing" @click="selected = service">Forget status</button>
                        </li>
                    </ul>
                    <EmptyState v-else :icon="Plug" :title="c.integrations?.services?.length ? t('No matching services') : t('No calls yet')" />
                </Panel>
            </div>

            <Panel title="Runtime" :icon="Activity">
                <dl class="cx-dl">
                    <dt>Queue connection</dt><dd>{{ environment.queue }}</dd>
                    <dt>Cache</dt><dd>{{ environment.cache }}</dd>
                    <dt>Time zone</dt><dd>{{ environment.timezone }}</dd>
                </dl>
            </Panel>
        </Deferred>
        <ConfirmDialog :open="!!selected" title="Forget integration status?" confirm-label="Forget status" :busy="removing" @close="selected = null" @confirm="forgetIntegration">
            <p>Remove the recorded status for {{ selected?.name }} ({{ selected?.endpoint ?? selected?.host }}). This does not disable or remove the integration. A new call will record its actual status again.</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminSystemHealth.css"></style>
