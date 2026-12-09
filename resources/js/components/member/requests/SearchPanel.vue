<script setup>
import { Play, Plus, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { t } from '../../../support/i18n.js';
import { GOOD_STATES, availability, requestLabel, requestState, requestable, titleKey, watchLinks } from '../../../support/requestAvailability.js';
import MxEmpty from '../MxEmpty.vue';
import MxNotice from '../MxNotice.vue';
import MxPoster from '../MxPoster.vue';
import MxSection from '../MxSection.vue';
import MxSkeleton from '../MxSkeleton.vue';
import MxStatus from '../MxStatus.vue';

// Search the catalogue and show the results; the page does the searching and loading.
const props = defineProps({
    search: String, type: String, target: Number, contentTypes: { type: Array, default: () => [] }, direct: Boolean,
    searching: Boolean, searchError: String, created: String,
    catalog: Object, catalogLoading: Boolean, catalogError: String,
    playback: [Object, Array], playbackLoading: Boolean, playbackError: String, checked: Object,
    canRequest: Boolean, busy: Boolean,
});
const emit = defineEmits(['search', 'retry-catalog', 'retry-playback', 'details', 'request']);

const query = ref(props.search ?? '');
watch(() => props.search, value => { query.value = value ?? ''; });
const ctx = () => ({ direct: props.direct, playback: props.playback, checked: props.checked });
const placeholder = () => (props.direct ? (props.type === 'tv' ? t('Series title') : t('Film title')) : t('Film or series title'));
const typeLabel = title => (title.type === 'tv' ? t('Series') : t('Film'));
</script>

<template>
    <MxSection id="catalog" :title="t('Search the catalogue')">
        <form class="search-form" role="search" :aria-label="t('Search the catalogue')" @submit.prevent="emit('search', { query, type })">
            <label v-if="contentTypes.length > 1" class="mx-field search-types"><span>{{ t('Content type') }}</span>
                <select :value="type" :disabled="searching" @change="emit('search', { query: query, type: $event.target.value })">
                    <option value="movie">{{ t('Films') }}</option><option value="tv">{{ t('Series') }}</option>
                </select>
            </label>
            <label class="mx-field search-query" for="catalog-query"><span>{{ t('Title') }}</span>
                <input id="catalog-query" v-model="query" class="mx-input" type="search" maxlength="100" :placeholder="placeholder()">
            </label>
            <button class="mx-btn mx-btn-primary" :disabled="searching"><Search :size="16" aria-hidden="true" />{{ t('Search') }}</button>
        </form>
        <p v-if="created" class="mx-hint" role="status">{{ created }}</p>
        <MxNotice v-if="searchError" tone="fail">{{ searchError }}</MxNotice>
    </MxSection>

    <MxSection v-if="search" id="results" :title="t('Results for “:search”', { search })">
        <div aria-live="polite">
            <p v-if="playbackLoading" class="mx-hint" role="status">{{ t('Checking your playback links…') }}</p>
            <MxNotice v-else-if="playbackError" tone="warn">
                {{ playbackError }}
                <template #actions><button class="mx-btn mx-btn-small" type="button" @click="emit('retry-playback')">{{ t('Retry playback check') }}</button></template>
            </MxNotice>
        </div>
        <MxSkeleton v-if="catalogLoading" :posters="6" :label="t('Searching the catalogue…')" />
        <MxNotice v-else-if="catalogError || catalog?.error" tone="fail" :title="catalogError || catalog.error">
            <template #actions><button class="mx-btn mx-btn-small" type="button" @click="emit('retry-catalog')">{{ t('Retry catalogue search') }}</button></template>
        </MxNotice>
        <MxEmpty v-else-if="catalog && !catalog.results.length" :title="t('No matching titles.')" :body="t('Check the spelling, or try a shorter title.')" />
        <ul v-else-if="catalog" class="mx-grid results" role="list" :aria-label="t('Results')" style="--mx-col: 14rem">
            <li v-for="title in catalog.results" :key="titleKey(title)" class="mx-card result">
                <MxPoster :src="title.poster" :title="title.title" :width="96" />
                <div class="result-body">
                    <h3>{{ title.title }}</h3>
                    <p class="mx-hint">{{ typeLabel(title) }}<template v-if="title.year"> · {{ title.year }}</template></p>
                    <MxStatus v-if="requestState(title, ctx())" :status="GOOD_STATES.includes(availability(title, ctx()).state) ? 'ready' : 'waiting'" :label="requestState(title, ctx())" />
                    <MxStatus v-if="availability(title, ctx()).inProgress && availability(title, ctx()).state !== 'queued'" status="processing" :label="t('Episodes in progress')" />
                    <ul v-if="watchLinks(title, ctx()).length" class="watch" role="list">
                        <li v-for="server in watchLinks(title, ctx())" :key="server.id">
                            <a class="mx-btn mx-btn-quiet mx-btn-small" :href="server.watch" target="_blank" rel="noopener noreferrer" :aria-label="t('Watch :title on :server', { title: title.title, server: server.name })">
                                <Play :size="14" aria-hidden="true" />{{ t('Watch on :server', { server: server.name }) }}
                            </a>
                        </li>
                    </ul>
                    <div class="result-actions">
                        <button class="mx-btn mx-btn-small" type="button" :aria-label="t('Details for :title', { title: title.title })" @click="emit('details', title)">{{ t('Details') }}</button>
                        <button v-if="requestable(title, ctx()) && canRequest && !playbackLoading" class="mx-btn mx-btn-primary mx-btn-small" type="button" :disabled="busy"
                            :aria-label="t('Request :title', { title: title.title })" @click="emit('request', title)">
                            <Plus :size="14" aria-hidden="true" />{{ requestLabel(title, ctx()) }}
                        </button>
                    </div>
                </div>
            </li>
        </ul>
    </MxSection>
</template>

<style scoped>
.search-form { display: flex; align-items: end; gap: .6rem; flex-wrap: wrap; }
.search-types { flex: 0 1 11rem; min-width: 0; }
.search-query { flex: 1 1 14rem; min-width: 0; }
.search-form .mx-input, .search-form select { width: 100%; min-width: 0; }
@media (max-width: 480px) { .search-types, .search-query { flex: 1 1 100%; } .search-form > button { width: 100%; } }
.result { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: .9rem; align-items: start; }
.result-body { display: grid; gap: .35rem; min-width: 0; }
.result-body h3 { font-size: 1rem; overflow-wrap: anywhere; }
.result-body p { margin: 0; }
.watch { display: grid; gap: .15rem; margin: 0; padding: 0; list-style: none; }
.result-actions { display: flex; gap: .4rem; flex-wrap: wrap; margin-top: .25rem; }
</style>
