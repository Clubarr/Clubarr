<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Panel from './Panel.vue';
import StatusBadge from './StatusBadge.vue';
import { dateTime, duration } from '../../support/format.js';

const props = defineProps({ rows: { type: Array, default: () => [] }, busy: Boolean });
const emit = defineEmits(['select', 'test']);
const filter = ref('all');
const search = ref('');
const statuses = {
    ok: ['ok', 'Last seen healthy'], fail: ['fail', 'Last call failed'], stale: ['warn', 'Stale observation'],
    unknown: ['info', 'Not observed'], unconfigured: ['off', 'Not configured'], disabled: ['off', 'Disabled'],
};
const circuitLabels = { disabled: 'Disabled', closed: 'Closed', cooldown: 'Cooldown / recovery lease', recovery_due: 'Ready to retry', unknown: 'Unknown' };
const groups = [
    { id: 'ok', label: 'Healthy observations', states: ['ok'] },
    { id: 'attention', label: 'Needs attention', states: ['fail', 'stale'] },
    { id: 'unknown', label: 'Not observed', states: ['unknown'] },
    { id: 'off', label: 'Inactive', states: ['unconfigured', 'disabled'] },
];
const counts = computed(() => groups.map(group => ({ ...group, count: props.rows.filter(row => group.states.includes(row.status)).length })));
const filtered = computed(() => props.rows.filter(row => {
    const query = search.value.trim().toLowerCase();
    return (filter.value === 'all' || groups.find(group => group.id === filter.value)?.states.includes(row.status))
        && (!query || [row.name, row.provider, row.endpoint].some(value => String(value ?? '').toLowerCase().includes(query)));
}));
function observedAt(timestamp) { return timestamp === null || timestamp === undefined ? '—' : dateTime(new Date(timestamp * 1000).toISOString()); }
function capabilityLabel(value) { return value.replaceAll('_', ' '); }
</script>

<template>
    <div class="cx-integration-overview">
        <div class="cx-stats">
            <button v-for="group in counts" :key="group.id" type="button" class="cx-stat" :class="{ 'is-warn': group.id === 'attention', 'is-selected': filter === group.id }" :aria-pressed="filter === group.id" @click="filter = filter === group.id ? 'all' : group.id">
                <span class="cx-stat-label">{{ group.label }}</span>
                <span class="cx-stat-value">{{ group.count }}</span>
            </button>
        </div>
        <div class="cx-actions cx-integration-filters">
            <label class="cx-field">Search connections<input v-model="search" type="search" placeholder="Name, provider or host"></label>
            <label class="cx-field">Status<select v-model="filter"><option value="all">All connections</option><option v-for="group in groups" :key="group.id" :value="group.id">{{ group.label }}</option></select></label>
            <span class="cx-hint" role="status">{{ filtered.length }} of {{ rows.length }} connections</span>
        </div>
        <div v-if="filtered.length" class="cx-grid cx-grid-3">
            <Panel v-for="row in filtered" :key="row.id" :title="row.name" :description="row.endpoint ?? 'No configured endpoint'">
                <template #actions><StatusBadge :status="statuses[row.status]?.[0] ?? 'info'" :label="statuses[row.status]?.[1] ?? 'Unknown'" /></template>
                <dl class="cx-dl">
                    <template v-if="row.plugin"><dt>Plugin</dt><dd>{{ row.plugin }}</dd></template>
                    <dt>Last success</dt><dd>{{ observedAt(row.last_success_at) }}</dd>
                    <dt>Last failure</dt><dd>{{ observedAt(row.last_failure_at) }}</dd>
                    <dt>Last error code</dt><dd>{{ row.last_status ?? '—' }}</dd>
                    <dt>Call duration</dt><dd>{{ duration(row.latency_ms) }}</dd>
                    <template v-for="(circuit, index) in row.circuits" :key="index">
                        <dt>{{ row.circuits.length > 1 ? (index === 0 ? 'Probe circuit' : 'API circuit') : 'Read circuit' }}</dt>
                        <dd>{{ circuitLabels[circuit.state] ?? 'Unknown' }}<span v-if="circuit.retry_after !== null"> · {{ circuit.retry_after }} s</span><span v-if="circuit.failures !== null"> · {{ circuit.failures }} failures</span></dd>
                    </template>
                </dl>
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
.cx-integration-overview { display: grid; gap: 1rem; }
.cx-integration-overview .cx-stat { text-align: start; cursor: pointer; }
.cx-integration-overview .cx-stat.is-selected { outline: 2px solid var(--cx-accent); outline-offset: -2px; }
.cx-integration-filters { align-items: end; }
.cx-integration-filters .cx-field { flex: 1 1 10rem; max-width: 22rem; }
.cx-integration-capabilities { margin-top: .9rem; font-size: .82rem; }
.cx-integration-capabilities summary { cursor: pointer; padding: .35rem 0; }
.cx-integration-capabilities ul { margin: .4rem 0; padding-inline-start: 1.3rem; overflow-wrap: anywhere; }
</style>
