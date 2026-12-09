<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Panel from './Panel.vue';
import StatusBadge from './StatusBadge.vue';
import { dateTime, duration } from '../../support/format.js';
import { groups, integrationGroups, matchingIntegrations } from '../../support/integrationStatus.js';

const props = defineProps({ rows: { type: Array, default: () => [] }, busy: Boolean });
const emit = defineEmits(['select', 'test']);
const filter = ref('all');
const search = ref('');
const statuses = {
    ok: ['ok', 'Last seen healthy'], fail: ['fail', 'Last call failed'], stale: ['warn', 'Stale observation'],
    unknown: ['info', 'Not observed'], unconfigured: ['off', 'Not configured'], disabled: ['off', 'Disabled'],
};
const circuitLabels = { disabled: 'Disabled', closed: 'Closed', cooldown: 'Cooldown / recovery lease', recovery_due: 'Ready to retry', unknown: 'Unknown' };
const counts = computed(() => integrationGroups(props.rows));
const filtered = computed(() => matchingIntegrations(props.rows, filter.value, search.value));
function observedAt(timestamp) { return timestamp === null || timestamp === undefined ? '—' : dateTime(new Date(timestamp * 1000).toISOString()); }
function capabilityLabel(value) { return value.replaceAll('_', ' '); }
</script>

<template>
    <div class="cx-integration-overview">
        <div class="cx-stats cx-integration-stats">
            <button v-for="group in counts" :key="group.id" type="button" class="cx-stat" :class="{ 'is-fail': group.id === 'fail', 'is-warn': group.id === 'unknown', 'is-selected': filter === group.id }" :aria-pressed="filter === group.id" @click="filter = filter === group.id ? 'all' : group.id">
                <span class="cx-stat-label">{{ group.label }}</span>
                <span class="cx-stat-value">{{ group.count }}</span>
            </button>
        </div>
        <div class="cx-actions cx-integration-filters">
            <label class="cx-field">Search connections<input v-model="search" type="search" placeholder="Name, provider or host"></label>
            <label class="cx-field">Status<select v-model="filter"><option value="all">All connections</option><option v-for="group in groups" :key="group.id" :value="group.id">{{ group.label }}</option></select></label>
            <span class="cx-hint" role="status">{{ filtered.length }} of {{ rows.length }} connections</span>
        </div>
        <div v-if="filtered.length" class="cx-grid cx-grid-3 cx-integration-cards">
            <Panel v-for="row in filtered" :key="row.id" :title="row.name" class="cx-integration-card">
                <template #actions><StatusBadge :status="statuses[row.status]?.[0] ?? 'info'" :label="statuses[row.status]?.[1] ?? 'Unknown'" /></template>
                <p class="cx-integration-endpoint" :title="row.endpoint ?? undefined">{{ row.endpoint ?? 'No configured endpoint' }}</p>
                <div class="cx-integration-metrics">
                    <div><span class="cx-hint">Last success</span><strong>{{ observedAt(row.last_success_at) }}</strong></div>
                    <div><span class="cx-hint">Call duration</span><strong>{{ duration(row.latency_ms) }}</strong></div>
                </div>
                <div v-if="row.monitoring" class="cx-integration-metrics">
                    <div><span class="cx-hint">Monitoring policy</span><strong>{{ row.monitoring.policy === 'auto' ? 'Auto' : row.monitoring.policy === 'native' ? 'Native API' : 'Tracearr only' }}</strong></div>
                    <div><span class="cx-hint">Tracearr mapping</span><strong>{{ row.monitoring.mapped ? 'Linked' : 'Not linked' }}</strong></div>
                    <div v-if="row.monitoring.state !== 'restricted'"><span class="cx-hint">Active source</span><strong>{{ row.monitoring.source === 'tracearr' ? 'Tracearr' : row.monitoring.source === 'native' ? 'Native API' : 'Not measured' }}{{ row.monitoring.fallback ? ' · Fallback' : '' }}</strong></div>
                    <div v-if="row.monitoring.state !== 'restricted'"><span class="cx-hint">Active streams</span><strong>{{ row.monitoring.streams ?? '—' }} · {{ row.monitoring.state }}</strong></div>
                </div>
                <div v-if="row.siloEvents" class="cx-integration-metrics">
                    <div><span class="cx-hint">Silo event listener</span><strong>{{ !row.siloEvents.enabled ? 'Disabled' : row.siloEvents.state === 'observed' ? 'Recently observed' : row.siloEvents.state === 'unavailable' || row.siloEvents.state === 'unsupported' ? 'Polling fallback' : 'Awaiting observation' }}</strong></div>
                    <div><span class="cx-hint">Last event signal</span><strong>{{ observedAt(row.siloEvents.last_signal_at) }}</strong></div>
                </div>
                <div v-if="row.events" class="cx-integration-metrics">
                    <div><span class="cx-hint">Tracearr event listener</span><strong>{{ !row.events.enabled ? 'Disabled' : row.events.state === 'observed' ? 'Recently observed' : row.events.state === 'unavailable' ? 'Polling fallback' : 'Awaiting observation' }}</strong></div>
                    <div><span class="cx-hint">Last event signal</span><strong>{{ observedAt(row.events.last_signal_at) }}</strong></div>
                </div>
                <details class="cx-integration-capabilities">
                    <summary>Diagnostics</summary>
                    <dl class="cx-dl">
                    <template v-if="row.plugin"><dt>Plugin</dt><dd>{{ row.plugin }}</dd></template>
                    <dt>Last failure</dt><dd>{{ observedAt(row.last_failure_at) }}</dd>
                    <dt>Last error code</dt><dd>{{ row.last_status ?? '—' }}</dd>
                    <template v-for="(circuit, index) in row.circuits" :key="index">
                        <dt>{{ row.circuits.length > 1 ? (index === 0 ? 'Probe circuit' : 'API circuit') : 'Read circuit' }}</dt>
                        <dd>{{ circuitLabels[circuit.state] ?? 'Unknown' }}<span v-if="circuit.retry_after !== null"> · {{ circuit.retry_after }} s</span><span v-if="circuit.failures !== null"> · {{ circuit.failures }} failures</span></dd>
                    </template>
                    </dl>
                </details>
                <details class="cx-integration-capabilities">
                    <summary>Adapter capabilities ({{ row.capabilities.length }})</summary>
                    <ul><li v-for="feature in row.capabilities" :key="feature">{{ capabilityLabel(feature) }}</li></ul>
                </details>
                <template #footer>
                    <div class="cx-actions">
                        <Link v-if="row.settings_url" class="cx-btn" :href="row.settings_url">{{ row.plugin ? 'Plugin settings' : 'Connection settings' }}</Link>
                        <button v-else-if="row.select_provider" type="button" class="cx-btn" :disabled="busy" @click="emit('select', row.select_provider)">Configure / test</button>
                        <button v-if="row.test_url" type="button" class="cx-btn" :disabled="busy" @click="emit('test', row.test_url)">Test connection</button>
                    </div>
                </template>
            </Panel>
        </div>
        <Panel v-else title="No matching connections"><p class="cx-hint">Change the search or status filter.</p><button class="cx-btn" type="button" @click="search = ''; filter = 'all'">Clear filters</button></Panel>
    </div>
</template>

<style scoped>
.cx-integration-overview { display: grid; gap: .85rem; min-width: 0; width: 100%; }
.cx-integration-overview > *, .cx-integration-cards > * { min-width: 0; }
.cx-integration-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .65rem; }
.cx-integration-stats .cx-stat { padding: .65rem .8rem; }
.cx-integration-stats .cx-stat-label { min-width: 0; overflow-wrap: anywhere; }
.cx-integration-card :deep(.cx-panel-head) { flex-wrap: wrap; align-items: flex-start; gap: .4rem; }
.cx-integration-card :deep(.cx-panel-head > div) { min-width: 0; max-width: 100%; }
.cx-integration-card :deep(.cx-panel-head h2) { overflow-wrap: anywhere; }
.cx-integration-card :deep(.cx-status) { white-space: normal; max-width: 100%; overflow-wrap: anywhere; }
.cx-integration-card :deep(.cx-status svg) { flex-shrink: 0; }
.cx-integration-card :deep(.cx-panel-body) { min-width: 0; }
.cx-integration-endpoint { overflow-wrap: anywhere; color: var(--cx-muted); font-size: .78rem; margin: 0 0 .65rem; }
.cx-integration-metrics { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
.cx-integration-metrics > div { display: grid; gap: .2rem; min-width: 0; overflow-wrap: anywhere; }
.cx-integration-metrics strong { font-size: .83rem; }
.cx-integration-card :deep(.cx-dl) { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); overflow-wrap: anywhere; }
.cx-integration-card :deep(.cx-btn) { max-width: 100%; white-space: normal; }
@media (max-width: 720px) {
    .cx-integration-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .cx-integration-cards { grid-template-columns: minmax(0, 1fr); }
    .cx-integration-card :deep(.cx-panel-head), .cx-integration-card :deep(.cx-panel-body) { padding: .7rem .8rem; }
    .cx-integration-card :deep(.cx-panel-foot) { padding: .55rem .8rem; }
}
.cx-integration-overview .cx-stat { text-align: start; cursor: pointer; }
.cx-integration-overview .cx-stat.is-selected { outline: 2px solid var(--cx-accent); outline-offset: -2px; }
.cx-integration-filters { align-items: end; }
.cx-integration-filters .cx-field { flex: 1 1 10rem; max-width: 22rem; min-width: 0; }
.cx-integration-filters input, .cx-integration-filters select { width: 100%; min-width: 0; max-width: 100%; }
.cx-integration-capabilities { margin-top: .9rem; font-size: .82rem; }
.cx-integration-capabilities summary { cursor: pointer; padding: .35rem 0; }
.cx-integration-capabilities ul { margin: .4rem 0; padding-inline-start: 1.3rem; overflow-wrap: anywhere; }
@media (max-width: 390px) {
    .cx-integration-filters .cx-field { flex-basis: 100%; max-width: none; }
}
</style>
