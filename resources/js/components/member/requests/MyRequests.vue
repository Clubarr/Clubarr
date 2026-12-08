<script setup>
import { computed, ref } from 'vue';
import { t } from '../../../support/i18n.js';
import { catalogueAction } from '../../../support/requestAvailability.js';
import { STATUSES, TYPES, countRequests, filterRequests } from '../../../support/requestFilters.js';
import MxEmpty from '../MxEmpty.vue';
import MxNotice from '../MxNotice.vue';
import MxSkeleton from '../MxSkeleton.vue';
import RequestEntry from './RequestEntry.vue';

// The member's requests, filtered by type and status over what is loaded.
const props = defineProps({
    history: Array, loading: Boolean, error: String,
    catalogueContext: { type: Object, default: () => ({ enabled: true, direct: false }) }, searchLink: Function,
    destinations: { type: Array, default: () => [] }, server: { type: String, default: 'all' }, limit: { type: Number, default: 20 },
    initialType: { type: String, default: 'all' }, initialStatus: { type: String, default: 'all' },
});
const emit = defineEmits(['retry', 'server', 'more', 'read', 'details']);

const type = ref(props.initialType);
const status = ref(props.initialStatus);
const counts = computed(() => countRequests(props.history, type.value));
// Seerr didn't answer: the saved requests are shown without their status, so there is nothing to filter by status.
const stale = computed(() => (props.history ?? []).some(entry => entry.stale));
const shown = computed(() => filterRequests(props.history, type.value, stale.value ? 'all' : status.value));
const filtered = computed(() => type.value !== 'all' || status.value !== 'all');
function reset() { type.value = 'all'; status.value = 'all'; }
const emptyTitle = computed(() => props.history?.length === 0 && !filtered.value
    ? (props.server === 'all' ? t('Your submitted requests will appear here.') : t('No requests for this server.'))
    : t('No requests match these filters.'));
</script>

<template>
    <section class="mx-section" id="history" aria-labelledby="history-heading">
        <div class="mx-section-head">
            <h2 id="history-heading" tabindex="-1">{{ t('My requests') }}</h2>
            <label v-if="destinations.length > 1" class="mx-field server-filter"><span>{{ t('Filter by server') }}</span>
                <select :value="server" @change="emit('server', $event.target.value)">
                    <option value="all">{{ t('All servers') }}</option>
                    <option v-for="entry in destinations" :key="entry.id" :value="entry.id">{{ entry.name }}</option>
                </select>
            </label>
        </div>
        <div aria-live="polite">
            <MxSkeleton v-if="loading" :lines="3" :label="t('Loading requests…')" />
            <MxNotice v-else-if="error" tone="fail" :title="error">
                <template #actions><button class="mx-btn mx-btn-small" type="button" @click="emit('retry')">{{ t('Retry history') }}</button></template>
            </MxNotice>
        </div>
        <template v-if="!loading && !error && history">
            <MxNotice v-if="stale" tone="warn" :title="t('The request service is not answering')">
                {{ t('These are the requests Clubarr saved. Their status shows again when the service is back.') }}
                <template #actions><button class="mx-btn mx-btn-small" type="button" @click="emit('retry')">{{ t('Retry history') }}</button></template>
            </MxNotice>
            <div v-if="history.length" class="filters">
                <div class="filter-label">{{ t('Content type') }}</div>
                <div class="filter" role="group" :aria-label="t('Filter by type')">
                    <button v-for="[key, label] in TYPES" :key="key" type="button" class="mx-btn mx-btn-small" :aria-pressed="type === key ? 'true' : 'false'" :class="{ 'mx-btn-primary': type === key }" @click="type = key">
                        {{ t(label) }} <span class="count">{{ counts.types[key] }}</span>
                    </button>
                </div>
                <div v-if="!stale" class="filter-label">{{ t('Request status') }}</div>
                <div v-if="!stale" class="filter" role="group" :aria-label="t('Filter by status')">
                    <button v-for="[key, label] in STATUSES" :key="key" type="button" class="mx-btn mx-btn-small" :aria-pressed="status === key ? 'true' : 'false'" :class="{ 'mx-btn-primary': status === key }" @click="status = key">
                        {{ t(label) }} <span class="count">{{ counts.statuses[key] }}</span>
                    </button>
                </div>
            </div>
            <ul v-if="shown.length" class="entries" role="list" :aria-label="t('My requests')">
                <RequestEntry v-for="entry in shown" :key="entry.key" :entry="entry" :details-action="catalogueAction(entry, catalogueContext)" :search-url="catalogueAction(entry, catalogueContext) === 'search' ? searchLink?.(entry) : undefined" @read="emit('read', $event)" @details="emit('details', $event)" />
            </ul>
            <MxEmpty v-else :title="emptyTitle">
                <button v-if="filtered" class="mx-btn mx-btn-small" type="button" @click="reset">{{ t('Show all requests') }}</button>
            </MxEmpty>
            <div v-if="history.length >= limit && limit < 100"><button class="mx-btn" type="button" @click="emit('more')">{{ t('Show older requests') }}</button></div>
        </template>
    </section>
</template>

<style scoped>
.server-filter { min-width: min(100%, 12rem); }
.filters { display: grid; gap: .5rem; }
.filter-label { color: var(--mx-muted); font-size: .8rem; font-weight: 600; }
.filter { display: flex; gap: .4rem; flex-wrap: wrap; }
.count { font-variant-numeric: tabular-nums; opacity: .75; }
.entries { display: grid; gap: .75rem; margin: 0; padding: 0; list-style: none; }
</style>
