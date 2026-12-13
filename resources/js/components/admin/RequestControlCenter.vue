<script setup>
import { themedIcon } from '../../../theme/roles.js';
import { Search } from '../../../theme/icons.js';
import { meter } from '../../../theme/measurements.js';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Panel from './Panel.vue';
import EmptyState from './EmptyState.vue';
import RequestSummaryCard from './RequestSummaryCard.vue';
import PortalPagination from '../PortalPagination.vue';
import { number } from '../../support/format.js';

const props = defineProps({ center: { type: Object, required: true } });
const filters = ref({ ...props.center.filters });
const busy = ref(false);
watch(() => props.center.filters, value => { filters.value = { ...value }; });
const metrics = computed(() => [
    { label: 'Total requests', value: props.center.totals.requests, icon: themedIcon('request', 'total'), status: '' },
    { label: 'Active Arr requests', value: props.center.totals.active, icon: themedIcon('request', 'active'), status: 'info', filter: 'active' },
    { label: 'Imported by Arr', value: props.center.totals.available, icon: themedIcon('request', 'imported'), status: 'ok', filter: 'available' },
    { label: 'Needs attention', value: props.center.totals.attention, icon: themedIcon('request', 'attention'), status: 'warn', filter: 'attention' },
    { label: 'Playback confirmed', value: props.center.totals.ready, icon: themedIcon('request', 'ready'), status: 'ok' },
    { label: 'Sent to Seerr', value: props.center.totals.seerr, icon: themedIcon('request', 'seerr'), status: 'info', filter: 'seerr' },
]);
const statusOptions = [
    ['queued', 'Queued'], ['processing', 'Processing'], ['partial', 'Partially imported'], ['available', 'Imported by Arr'],
    ['declined', 'Declined'], ['cancelled', 'Cancelled'], ['expired', 'Deadline reached'], ['seerr', 'Sent to Seerr'],
    ['unknown', 'Unknown'], ['attention', 'Needs attention'],
];
const pipeline = computed(() => statusOptions.filter(([key]) => key !== 'attention').map(([key, label]) => ({ key, label, count: props.center.pipeline[key] ?? 0 })));
const hasFilters = computed(() => Object.values(filters.value).some(Boolean));
function apply() {
    router.get(props.center.links.self, Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value)), { preserveState: true, preserveScroll: true, replace: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
}
function clear() {
    filters.value = { search: '', source: '', status: '', origin: '', type: '' };
    apply();
}
function selectStatus(status) {
    filters.value.status = status;
    apply();
}
</script>

<template>
    <div class="rc-center">
        <p class="cx-hint">Local Clubarr request history, including requests sent from community wishes. Seerr status is external and not checked here. Import is not a guarantee of playback.</p>
        <div class="rc-metrics">
            <div v-for="metric in metrics" :key="metric.label" class="rc-metric" :class="'is-' + metric.status">
                <component :is="metric.icon" data-icon-role="navigation" aria-hidden="true" />
                <span>{{ metric.label }}</span>
                <strong>{{ number(metric.value) }}</strong>
            </div>
        </div>
        <div class="rc-overview">
            <Panel title="Request pipeline" description="All saved request records, independent of list filters.">
                <div class="rc-pipeline">
                    <button v-for="stage in pipeline" :key="stage.key" type="button" class="rc-stage" :disabled="busy" @click="selectStatus(stage.key)">
                        <span>{{ stage.label }}</span><strong>{{ number(stage.count) }}</strong>
                        <span class="rc-track" aria-hidden="true"><span :class="'stage-' + stage.key" :style="meter((center.totals.requests ? stage.count / center.totals.requests * 100 : 0))" /></span>
                    </button>
                </div>
            </Panel>
            <Panel title="Quota and origins" description="All-time recorded member request units, excluding community wishes; not weekly remaining quota.">
                <dl class="rc-quota">
                    <div><dt>Recorded units</dt><dd>{{ number(center.totals.units) }}</dd></div>
                    <div><dt>Refunded units</dt><dd>{{ number(center.totals.refunded) }}</dd></div>
                    <div><dt>Net used units</dt><dd>{{ number(center.totals.netUnits) }}</dd></div>
                    <div><dt>Community wish requests</dt><dd>{{ number(center.totals.wishes) }}</dd></div>
                </dl>
                <template v-if="center.links.analytics" #footer><Link :href="center.links.analytics" class="cx-btn">Request analytics</Link></template>
            </Panel>
        </div>
        <Panel v-if="center.policy" title="Request policies" description="Current configuration, not the policy used when historical requests were submitted.">
            <dl class="rc-quota">
                <div><dt>Request provider</dt><dd>{{ center.policy.provider === 'seerr' ? 'Seerr' : 'Radarr / Sonarr' }}</dd></div>
                <div><dt>Configuration</dt><dd>{{ center.policy.configured ? 'Configured (not a live connection check)' : 'Not configured' }}</dd></div>
                <div><dt>Quota window</dt><dd>Rolling {{ center.policy.windowDays }} days</dd></div>
                <div><dt>Request units</dt><dd>{{ center.policy.provider === 'seerr' ? 'One per title' : 'One per film or selected missing episode' }}</dd></div>
            </dl>
            <p class="cx-hint">Group defaults use the most generous rule unless an individual override is set. Community wishes do not consume member quota.</p>
            <p class="cx-hint">{{ center.policy.provider === 'seerr' ? 'Seerr controls external approval; Clubarr does not verify its approval rules here.' : 'Direct requests use the existing access, availability and quota checks; no separate manual approval workflow is configured here.' }}</p>
            <template v-if="center.links.settings" #footer><Link :href="center.links.settings" class="cx-btn">Manage request settings</Link></template>
        </Panel>
        <Panel title="All requests" :description="number(center.records.total) + ' matching records'">
            <form class="rc-filters" @submit.prevent="apply">
                <label class="cx-field">Search titles<input v-model="filters.search" type="search" maxlength="100" placeholder="Film or series"></label>
                <label class="cx-field">Status<select v-model="filters.status"><option value="">All statuses</option><option v-for="[key, label] in statusOptions" :key="key" :value="key">{{ label }}</option></select></label>
                <label class="cx-field">Source<select v-model="filters.source"><option value="">All sources</option><option value="radarr">Radarr</option><option value="sonarr">Sonarr</option><option value="seerr">Seerr</option><option value="unknown">Unknown</option></select></label>
                <label class="cx-field">Content<select v-model="filters.type"><option value="">All content</option><option value="movie">Movies</option><option value="tv">Series</option></select></label>
                <label class="cx-field">Origin<select v-model="filters.origin"><option value="">All origins</option><option value="member">Member requests</option><option value="wish">Community wishes</option></select></label>
                <div class="cx-actions"><button class="cx-btn is-primary" :disabled="busy"><Search data-icon-role="action" aria-hidden="true" /> Apply</button><button v-if="hasFilters" type="button" class="cx-btn" :disabled="busy" @click="clear">Clear</button></div>
            </form>
            <EmptyState v-if="!center.records.data.length" title="No matching requests" text="Try clearing filters or check again when new requests arrive." />
            <div v-else class="rc-list"><RequestSummaryCard v-for="entry in center.records.data" :key="entry.id" :entry="entry" /></div>
            <PortalPagination :records="center.records" label="Request history pages" />
        </Panel>
    </div>
</template>

<style scoped src="../../../theme/components/admin/RequestControlCenter.css"></style>
