<script setup>
import { Deferred, router, useForm, usePage } from '@inertiajs/vue3';
import { Clapperboard, Search, Sparkles } from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import { focusFragment } from '../support/focusFragment.js';
import { requestStates as states } from '../support/requestStates.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, search: String,
    catalog: Object, history: Array, remaining: Number, canSubmit: Boolean, submitUrl: String,
    target: Number, targets: Array, type: String, seerrEnabled: Boolean, quoteUrl: String,
});
const page = usePage();
const query = ref(props.search);
const searching = ref(false);
const form = useForm({ type: '', tmdb: 0, search: '', target: 0, season: null, cost: null, episodes: null });
const direct = computed(() => props.target > 0);
const destination = computed(() => props.targets.find(server => server.id === props.target));
const error = computed(() => Object.values(form.errors)[0]);
const quote = ref(null);
const quoteError = ref('');
const selectedSeason = ref(null);
const selectedEpisodes = ref([]);
const dialog = ref(null);
const selectedTitle = ref(null);
const season = computed(() => quote.value?.seasons.find(entry => entry.number === selectedSeason.value));
const cost = computed(() => !selectedTitle.value ? null : !direct.value ? 1 :
    selectedTitle.value.type === 'tv' ? selectedEpisodes.value.length : season.value?.cost ?? null);
let quoteRequest;
onMounted(() => focusFragment(/^history-heading$/));

watch(season, value => { selectedEpisodes.value = [...(value?.episodes ?? [])]; });
watch(() => props.search, value => { query.value = value; });

function searchCatalog(target = props.target, type = props.type) {
    router.get(props.urls.requests, { target, type, search: query.value.trim() || undefined }, {
        preserveState: true,
        replace: true,
        onStart: () => { searching.value = true; },
        onFinish: () => { searching.value = false; },
    });
}

async function startRequest(title) {
    selectedTitle.value = title;
    quote.value = null;
    quoteError.value = '';
    selectedSeason.value = null;
    form.clearErrors();
    await nextTick();
    dialog.value.showModal();
    if (!direct.value) return;

    quoteRequest?.abort();
    const request = new AbortController();
    quoteRequest = request;
    try {
        const url = new URL(props.quoteUrl, window.location.origin);
        url.search = new URLSearchParams({ target: props.target, type: title.type, tmdb: title.tmdb });
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
        const data = await response.json();
        if (request.signal.aborted) return;
        if (!response.ok) throw new Error(data.message);
        quote.value = data;
        selectedSeason.value = data.seasons[0]?.number ?? null;
    } catch (error) {
        if (!request.signal.aborted) {
            quoteError.value = error instanceof Error ? error.message : 'Availability could not be checked.';
        }
    }
}

function closeRequest() {
    quoteRequest?.abort();
    selectedTitle.value = null;
}

function submitRequest(title) {
    form.type = title.type;
    form.tmdb = title.tmdb;
    form.search = props.search;
    form.target = props.target;
    form.season = direct.value ? selectedSeason.value : null;
    form.cost = direct.value ? cost.value : null;
    form.episodes = direct.value && title.type === 'tv' ? selectedEpisodes.value : null;
    form.post(props.submitUrl, { preserveScroll: true, onSuccess: () => dialog.value?.close() });
}
</script>

<template>
    <AppShell title="Requests" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><h1>Requests</h1><p class="muted request-intro">Find a film or series and see where your requests stand.</p></div>
            <div class="surface request-allowance">
                <template v-if="canSubmit">
                    <strong>{{ remaining === null ? 'Unlimited' : remaining }}</strong>
                    <span class="muted">{{ remaining === null ? 'requests' : `remaining this week${targets.length ? ' across all servers' : ''}` }}</span>
                </template>
                <span v-else class="muted">Activate media access to send requests.</span>
            </div>
        </header>
        <section class="surface section" aria-labelledby="catalog-heading">
            <h2 id="catalog-heading"><Search :size="19" /> Search the catalogue</h2>
            <div v-if="targets.length" class="form-grid request-filters">
                <label for="request-target">Destination
                    <select id="request-target" :value="target" :disabled="searching" @change="searchCatalog(Number($event.target.value), '')">
                        <option v-for="server in targets" :key="server.id" :value="server.id">{{ server.name }}</option>
                        <option v-if="seerrEnabled" :value="0">Seerr</option>
                    </select>
                </label>
                <label v-if="destination && destination.types.length > 1" for="request-type">Content type
                    <select id="request-type" :value="type" :disabled="searching" @change="searchCatalog(target, $event.target.value)">
                        <option value="movie">Films</option><option value="tv">Series</option>
                    </select>
                </label>
            </div>
            <form class="inline search" @submit.prevent="searchCatalog()">
                <label class="sr-only" for="catalog-query">Title</label>
                <input id="catalog-query" v-model="query" type="search" maxlength="100" :placeholder="direct ? (type === 'tv' ? 'Series title' : 'Film title') : 'Film or series title'">
                <button class="button primary" :disabled="searching">Search</button>
            </form>
            <p v-if="page.flash.requestCreated" class="request-message" role="status">{{ page.flash.requestCreated }}</p>
            <p v-if="error" class="request-message request-error" role="alert">{{ error }}</p>
        </section>

        <section v-if="search" class="surface section" aria-labelledby="results-heading">
            <h2 id="results-heading">Results for “{{ search }}”</h2>
            <Deferred data="catalog">
                <template #fallback><p class="muted" role="status">Searching…</p></template>
                <p v-if="catalog.error" class="request-error" role="alert">{{ catalog.error }}</p>
                <p v-else-if="!catalog.results.length" class="muted">No matching titles.</p>
                <div v-else class="catalog-grid">
                    <article v-for="title in catalog.results" :key="`${title.type}-${title.tmdb}`" class="catalog-card">
                        <div class="catalog-poster">
                            <Clapperboard :size="24" aria-hidden="true" />
                            <img v-if="title.poster" :src="title.poster" alt="" loading="lazy"
                                @error="$event.target.hidden = true">
                        </div>
                        <div><h3>{{ title.title }}</h3>
                            <p class="muted">{{ title.type === 'tv' ? 'Series' : 'Film' }}<template v-if="title.year"> · {{ title.year }}</template></p>
                        </div>
                        <span v-if="title.state !== 'none'" class="pill" :class="{ good: title.state === 'available' }">{{ states[title.state] }}</span>
                        <button v-else-if="canSubmit && remaining !== 0" class="button secondary" :disabled="form.processing"
                            :aria-label="`Request ${title.title}`" @click="startRequest(title)">{{ direct ? (title.type === 'tv' ? 'Choose episodes' : 'Check availability') : 'Review request' }}</button>
                    </article>
                </div>
            </Deferred>
        </section>

        <section class="surface section" aria-labelledby="history-heading">
            <h2 id="history-heading" tabindex="-1"><Sparkles :size="19" /> My requests</h2>
            <Deferred data="history">
                <template #fallback><p class="muted" role="status">Loading requests…</p></template>
                <ul v-if="history.length" class="lines">
                    <li v-for="entry in history" :key="entry.key">
                        <div>
                            <strong>{{ entry.title }}<template v-if="entry.season !== null && entry.season !== undefined"> · Season {{ entry.season }}</template></strong>
                            <span v-if="entry.server">{{ entry.server }} · {{ entry.fulfilled }} of {{ entry.cost }} {{ entry.season == null ? 'available' : 'episodes available' }}</span>
                            <progress v-if="entry.season != null && entry.cost > 1" class="request-progress" :value="entry.fulfilled" :max="entry.cost" :aria-label="entry.title + ' availability'"></progress>
                            <span v-if="entry.refund">{{ entry.refund }} {{ entry.refund === 1 ? 'request' : 'requests' }} returned to your quota</span>
                            <span v-else-if="entry.deadline && ['queued', 'processing', 'partial'].includes(entry.status)">Deadline {{ entry.deadline }}</span>
                        </div>
                        <div class="inline history-actions">
                        <a v-if="entry.watch" class="button secondary" :href="entry.watch" target="_blank" rel="noopener noreferrer">Open {{ entry.server }}</a>
                        <span class="pill" :class="{ good: entry.status === 'available', caution: entry.status === 'declined' }">{{ states[entry.status] ?? entry.status }}</span>
                        </div>
                    </li>
                </ul>
                <p v-else class="muted">Your submitted requests will appear here.</p>
            </Deferred>
        </section>
        <dialog ref="dialog" class="surface editor" aria-labelledby="request-confirmation" @close="closeRequest">
            <form v-if="selectedTitle" @submit.prevent="submitRequest(selectedTitle)">
                <h2 id="request-confirmation">{{ selectedTitle.title }}</h2>
                <p class="muted">{{ destination?.name ?? 'Seerr' }}</p>
                <p v-if="!direct">
                    <strong>Uses 1 request</strong><template v-if="remaining !== null"> · {{ remaining }} remaining this week</template>
                    <template v-if="selectedTitle.type === 'tv'">. Sends the whole series to Seerr.</template>
                </p>
                <p v-else-if="quoteError" class="request-error" role="alert">{{ quoteError }}</p>
                <p v-else-if="!quote" class="muted" role="status">Checking availability…</p>
                <p v-else-if="!quote.seasons.length" class="muted">There is nothing to request. The title may already be available or in progress.</p>
                <template v-else>
                    <label v-if="selectedTitle.type === 'tv'">Season
                        <select v-model="selectedSeason">
                            <option v-for="season in quote.seasons" :key="season.number" :value="season.number">
                                Season {{ season.number }} · {{ season.cost }} {{ season.cost === 1 ? 'missing episode' : 'missing episodes' }}
                            </option>
                        </select>
                    </label>
                    <fieldset v-if="selectedTitle.type === 'tv' && season" class="episode-picker">
                        <legend>Episodes</legend>
                        <label v-for="episode in season.episodes" :key="episode">
                            <input v-model="selectedEpisodes" type="checkbox" :value="episode"> Episode {{ episode }}
                        </label>
                    </fieldset>
                    <p aria-live="polite"><strong>{{ cost ? `Uses ${cost} ${cost === 1 ? 'request' : 'requests'}` : 'Select episodes to continue' }}</strong><template v-if="remaining !== null"> · {{ remaining }} remaining this week</template></p>
                    <p v-if="remaining !== null && cost > remaining" class="request-error">Your remaining quota is too low for this request.</p>
                </template>
                <p v-if="error" class="request-error" role="alert">{{ error }}</p>
                <div class="dialog-actions">
                    <button class="button secondary" type="button" @click="dialog.close()">Close</button>
                    <button v-if="cost" class="button primary" :disabled="form.processing || (remaining !== null && cost > remaining)">Send request</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.request-progress { width: min(12rem, 100%); height: .4rem; accent-color: var(--accent); }
.history-actions { justify-content: flex-end; }
.request-allowance { display: flex; flex-wrap: wrap; align-items: baseline; gap: .45rem; padding: .65rem .85rem; }
.request-allowance strong { font-size: 1.3rem; line-height: 1; font-variant-numeric: tabular-nums; }
</style>
