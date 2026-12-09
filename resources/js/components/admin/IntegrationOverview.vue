<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Panel from './Panel.vue';
import StatusBadge from './StatusBadge.vue';
import { dateTime, duration } from '../../support/format.js';
import { configuredConnections, groups, integrationGroups, integrationSections, matchingIntegrations } from '../../support/integrationStatus.js';

const props = defineProps({ rows: { type: Array, default: () => [] }, busy: Boolean });
const emit = defineEmits(['select', 'test', 'probe', 'remove']);
const filter = ref('all');
const search = ref('');
const showUnused = ref(false);
const statuses = {
    ok: ['ok', 'Last seen healthy'], fail: ['fail', 'Last call failed'], stale: ['warn', 'Stale observation'],
    unknown: ['info', 'Not observed'], unconfigured: ['off', 'Not configured'], disabled: ['off', 'Disabled'],
};
const circuitLabels = { disabled: 'Disabled', closed: 'Closed', cooldown: 'Cooldown / recovery lease', recovery_due: 'Ready to retry', unknown: 'Unknown' };
const visible = computed(() => configuredConnections(props.rows, showUnused.value));
const counts = computed(() => integrationGroups(visible.value));
const filtered = computed(() => matchingIntegrations(visible.value, filter.value, search.value));
const sections = computed(() => integrationSections(filtered.value));
const cardCount = computed(() => sections.value.reduce((sum, section) => sum + section.cards.length, 0));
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
            <label class="cx-check cx-integration-unused"><input v-model="showUnused" type="checkbox"><span>Show unused providers</span></label>
            <span class="cx-hint cx-integration-count" role="status">{{ filtered.length }} of {{ visible.length }} connections · {{ cardCount }} cards</span>
        </div>
        <div v-if="cardCount" class="cx-integration-sections">
            <section v-for="section in sections" :key="section.id" class="cx-integration-section-group" :aria-label="section.label">
                <header class="cx-integration-section-head"><h2>{{ section.label }}</h2><span class="cx-hint">{{ section.cards.length }} cards</span></header>
                <div class="cx-grid cx-grid-3 cx-integration-cards">
            <template v-for="group in section.cards" :key="group.id">
            <Panel v-for="row in [group.row]" :key="row.id" :title="group.members.length > 1 ? row.name.split(' · ')[0] + ' · Shared' : row.name" class="cx-integration-card">
                <template #actions><StatusBadge :status="statuses[row.status]?.[0] ?? 'info'" :label="statuses[row.status]?.[1] ?? 'Unknown'" /></template>
                <p class="cx-integration-endpoint" :title="row.endpoint ?? undefined">{{ row.endpoint ?? 'No configured endpoint' }}</p>
                <p v-if="group.members.length > 1" class="cx-hint">Used by {{ group.members.length }} media servers</p>
                <div class="cx-integration-metrics">
                    <div><span class="cx-hint">Last success</span><strong>{{ observedAt(row.last_success_at) }}</strong></div>
                    <div><span class="cx-hint">Call duration</span><strong>{{ duration(row.latency_ms) }}</strong></div>
                    <div v-if="row.probe_at"><span class="cx-hint">Last connection check</span><strong>{{ observedAt(row.probe_at) }}</strong></div>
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
                        <button v-if="row.probe_id" type="button" class="cx-btn" :disabled="busy" @click="emit('probe', row.probe_id)">Test now</button>
                        <button v-if="row.test_url" type="button" class="cx-btn" :disabled="busy" @click="emit('test', row.test_url)">Test connection</button>
                        <template v-if="!row.remove_url">
                            <Link v-if="row.settings_url" class="cx-btn" :href="row.settings_url">{{ row.plugin ? 'Plugin settings' : 'Connection settings' }}</Link>
                            <button v-else-if="row.select_provider" type="button" class="cx-btn" :disabled="busy" @click="emit('select', row.select_provider)">{{ row.status === 'unconfigured' ? 'Add' : 'Edit' }}</button>
                            <button v-if="row.select_provider && row.status !== 'unconfigured'" type="button" class="cx-btn is-danger" :disabled="busy" @click="emit('remove', row)">Remove</button>
                        </template>
                    </div>
                    <div v-if="row.remove_url" class="cx-shared-connections">
                        <div v-for="member in group.members" :key="member.id" class="cx-shared-connection">
                            <strong>{{ member.scope_name }}</strong>
                            <div class="cx-actions">
                                <Link class="cx-btn" :href="member.settings_url">Edit</Link>
                                <button type="button" class="cx-btn is-danger" :disabled="busy" @click="emit('remove', member)">Remove</button>
                            </div>
                        </div>
                    </div>
                </template>
            </Panel>
            </template>
                </div>
            </section>
        </div>
        <Panel v-else title="No matching connections"><p class="cx-hint">Add an integration or change the search or status filter.</p><button class="cx-btn" type="button" @click="search = ''; filter = 'all'">Clear filters</button></Panel>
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
.cx-integration-filters { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, auto); gap: .5rem .85rem; align-items: end; }
.cx-integration-filters .cx-field { min-width: 0; }
.cx-integration-filters input[type=search], .cx-integration-filters select { width: 100%; min-width: 0; max-width: 100%; }
.cx-integration-filters .cx-integration-unused { display: flex; align-items: center; gap: .45rem; min-width: 0; min-height: 2.4rem; overflow-wrap: anywhere; }
.cx-integration-unused input[type=checkbox] { flex: none; width: auto; min-width: 0; }
.cx-integration-count { grid-column: 1 / -1; justify-self: end; overflow-wrap: anywhere; }
.cx-integration-sections, .cx-integration-section-group { display: grid; gap: .75rem; min-width: 0; }
.cx-integration-sections { gap: 1.4rem; }
.cx-integration-section-head { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
.cx-integration-section-head h2 { font-size: 1rem; margin: 0; }
.cx-integration-cards { align-items: start; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); }
.cx-integration-card :deep(.cx-panel-body) { display: grid; gap: .45rem; }
.cx-shared-connections { display: grid; gap: .45rem; margin-top: .6rem; }
.cx-shared-connection { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .4rem; border-top: 1px solid var(--cx-line); padding-top: .45rem; font-size: .82rem; overflow-wrap: anywhere; }
.cx-integration-capabilities { margin-top: .9rem; font-size: .82rem; }
.cx-integration-capabilities summary { cursor: pointer; padding: .35rem 0; }
.cx-integration-capabilities ul { margin: .4rem 0; padding-inline-start: 1.3rem; overflow-wrap: anywhere; }
@media (max-width: 760px) {
    .cx-integration-filters { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .cx-integration-unused, .cx-integration-count { grid-column: 1 / -1; justify-self: start; }
}
@media (max-width: 420px) { .cx-integration-filters { grid-template-columns: minmax(0, 1fr); } }
</style>
