<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Bell, Clapperboard, Play, Search, Sparkles } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import RequestAccess from '../components/RequestAccess.vue';
import { focusFragment } from '../support/focusFragment.js';
import { requestStates as states } from '../support/requestStates.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, search: String,
    catalog: Object, history: Array, playback: [Object, Array], remaining: Number, canSubmit: Boolean, submitUrl: String, submissionUrl: String,
    target: Number, type: String, contentTypes: Array, canVerifyPlayback: Boolean, quoteUrl: String, requestTitleId: Number, requestTitleType: String,
    catalogEnabled: Boolean, mailEnabled: Boolean, historyDestinations: Array, historyServer: String, historyLimit: Number, requestAccess: Object, ownAdminUrl: String, enableOwnUrl: String,
});
const page = usePage();
const query = ref(props.search);
const selfPermission = useForm({ seerr_access: true, override_access: true, return_to_requests: true });
const searching = ref(false);
const catalogLoading = ref(false);
const historyLoading = ref(false);
const playbackLoading = ref(false);
const searchError = ref('');
const catalogError = ref('');
const historyError = ref('');
const playbackError = ref('');
const submitError = ref('');
const submission = ref(null);
const verification = ref('');
let submissionKey = null;
const form = useForm({ type: '', tmdb: 0, search: '', target: 0, season: null, cost: null, episodes: null, email: false, submission_key: null });
const direct = computed(() => props.target > 0);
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
const episodeStates = {
    ready: 'Ready to watch', imported: 'Imported', refunded: 'Quota returned',
    queued: 'Queued', pending: 'Awaiting import', unknown: 'Status unavailable',
};
const watchLinks = title => props.playback?.[title.tmdb] ?? [];
const requestState = title => title.state === 'available' && direct.value && !watchLinks(title).length
    ? 'Imported · awaiting library confirmation' : states[title.state];
const requestable = title => (title.state === 'none' || (direct.value && title.state === 'partial'))
    && (title.type !== 'movie' || !watchLinks(title).length);
let openedWish = false;
watch(() => [props.catalog, props.playback, playbackError.value], () => {
    loadPlayback();
    if (openedWish || !props.requestTitleId || !props.canSubmit || props.remaining === 0
        || (props.canVerifyPlayback && props.playback === undefined && !playbackError.value)) return;
    const match = props.catalog?.results.find(title => title.tmdb === props.requestTitleId && title.type === props.requestTitleType && requestable(title));
    if (match) {
        openedWish = true;
        startRequest(match);
    }
});

watch([() => props.history, historyLoading], async ([history, loading]) => {
    if (!history || loading) return;
    await nextTick();
    focusFragment(/^request-\d+$/);
});

function inlineFailure(message, target) {
    return response => {
        target.value = response?.status ? `${message} (HTTP ${response.status})` : message;
        return false;
    };
}

const sections = {
    catalog: { loading: catalogLoading, error: catalogError, message: 'Catalogue search failed.' },
    history: { loading: historyLoading, error: historyError, message: 'Could not load your request history.' },
    playback: { loading: playbackLoading, error: playbackError, message: 'Playback links could not be checked.' },
};

function reloadSection(section, extra = [], retry = true) {
    const state = sections[section];
    if (state.loading.value) return;
    const { loading, error: target, message } = state;
    target.value = '';
    loading.value = true;
    let retrying = false;
    router.reload({
        only: [section, ...extra],
        deferredProps: true,
        preserveErrors: true,
        onCancelToken: token => { state.cancel = token.cancel; },
        onHttpException: response => {
            if (section === 'catalog' && retry && response?.status >= 500) {
                retrying = true;
                state.timer = window.setTimeout(() => {
                    state.timer = null;
                    loading.value = false;
                    reloadSection(section, extra, false);
                }, 700);
                return false;
            }
            return inlineFailure(message, target)(response);
        },
        onNetworkError: inlineFailure(message, target),
        onFinish: () => { if (!retrying) loading.value = false; state.cancel = null; },
    });
}

function loadCatalog() {
    if (props.catalogEnabled && props.search && props.catalog === undefined) reloadSection('catalog');
}

function loadHistory() {
    if (props.history === undefined) reloadSection('history');
}

function loadPlayback() {
    if (props.canVerifyPlayback && props.catalog?.results.length && props.playback === undefined && !playbackError.value) {
        reloadSection('playback');
    }
}

function loadSections() {
    loadCatalog();
    loadHistory();
    if (props.playback === undefined) playbackError.value = '';
    loadPlayback();
}

function cancelSectionLoads() {
    Object.values(sections).forEach(state => {
        state.cancel?.();
        if (state.timer) {
            clearTimeout(state.timer);
            state.timer = null;
            state.loading.value = false;
        }
    });
}

let removeNavigationListener;
onMounted(() => {
    removeNavigationListener = router.on('start', event => {
        if (!event.detail.visit.async) cancelSectionLoads();
    });
    loadSections();
    focusFragment(/^(history-heading|request-\d+)$/);
});
onUnmounted(() => {
    removeNavigationListener?.();
    cancelSectionLoads();
});
watch(() => page.url, loadSections);

function filterHistory(server, limit = 20) {
    historyError.value = '';
    router.get(props.urls.requests, {
        target: props.catalogEnabled ? props.target : undefined,
        type: props.type || undefined,
        search: props.search || undefined,
        historyServer: server === 'all' ? undefined : server,
        historyLimit: limit > 20 ? limit : undefined,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: loadSections,
        onHttpException: inlineFailure('Could not load your request history.', historyError),
        onNetworkError: inlineFailure('Could not load your request history.', historyError),
    });
}

watch(season, value => { selectedEpisodes.value = [...(value?.episodes ?? [])]; });
watch(() => props.search, value => { query.value = value; });

function searchCatalog(target = props.target, type = props.type) {
    router.get(props.urls.requests, { target, type, search: query.value.trim() || undefined,
        historyServer: props.historyServer === 'all' ? undefined : props.historyServer, historyLimit: props.historyLimit > 20 ? props.historyLimit : undefined }, {
        preserveState: true,
        replace: true,
        onStart: () => { searching.value = true; searchError.value = ''; },
        onSuccess: loadSections,
        onHttpException: inlineFailure('Catalogue search failed.', searchError),
        onNetworkError: inlineFailure('Catalogue search failed. Check your connection and try again.', searchError),
        onFinish: () => { searching.value = false; },
    });
}

async function startRequest(title) {
    selectedTitle.value = title;
    submissionKey = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
    submission.value = null;
    verification.value = '';
    submitError.value = '';
    form.clearErrors();
    form.email = false;
    await nextTick();
    dialog.value.showModal();
    if (direct.value) loadQuote(title);
}

async function loadQuote(title) {
    quote.value = null;
    quoteError.value = '';
    selectedSeason.value = null;
    quoteRequest?.abort();
    const request = new AbortController();
    quoteRequest = request;
    try {
        const url = new URL(props.quoteUrl, window.location.origin);
        url.search = new URLSearchParams({ target: props.target, type: title.type, tmdb: title.tmdb });
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok) {
            const data = await response.json().catch(() => null);
            if (request.signal.aborted) return;
            throw new Error(response.status === 409 && typeof data?.message === 'string'
                ? data.message : `Availability check failed (HTTP ${response.status}).`);
        }
        const data = await response.json();
        if (request.signal.aborted) return;
        if (!Array.isArray(data.seasons)) throw new Error('Invalid availability response.');
        quote.value = data;
        selectedSeason.value = data.seasons[0]?.number ?? null;
    } catch (error) {
        if (!request.signal.aborted) {
            quoteError.value = error instanceof Error && ! (error instanceof SyntaxError) && ! (error instanceof TypeError)
                ? error.message : 'Availability could not be checked. Try again.';
        }
    }
}

async function verifySubmission() {
    const key = submissionKey;
    if (!key || verification.value === 'checking') return;
    verification.value = 'checking';
    try {
        const response = await fetch(props.submissionUrl.replace('SUBMISSION_KEY', key), {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (submissionKey !== key) return;
        submission.value = data.request;
        verification.value = submission.value ? 'saved' : 'missing';
    } catch {
        if (submissionKey === key) verification.value = 'unavailable';
    }
}

function handleSubmissionError(response) {
    inlineFailure('Request submission failed.', submitError)(response);
    verifySubmission();
    return false;
}

function closeRequest() {
    quoteRequest?.abort();
    selectedTitle.value = null;
    submissionKey = null;
}

function submitRequest(title) {
    if (form.processing || submission.value || (submitError.value && (!direct.value || verification.value !== 'missing'))) return;
    if (!submitError.value) {
        form.type = title.type;
        form.tmdb = title.tmdb;
        form.search = props.search;
        form.target = props.target;
        form.season = direct.value ? selectedSeason.value : null;
        form.cost = direct.value ? cost.value : null;
        form.episodes = direct.value && title.type === 'tv' ? [...selectedEpisodes.value] : null;
        form.submission_key = submissionKey;
    }
    form.post(props.submitUrl, {
        preserveScroll: true,
        onHttpException: handleSubmissionError,
        onNetworkError: handleSubmissionError,
        onError: () => {
            submitError.value = '';
            verification.value = '';
            loadSections();
        },
        onSuccess: () => {
            dialog.value?.close();
            loadSections();
        },
    });
}

function showSavedRequest() {
    const anchor = submission.value.anchor;
    dialog.value.close();
    window.location.hash = anchor;
    sections.history.cancel?.();
    reloadSection('history', ['remaining']);
    focusFragment(/^(history-heading|request-\d+)$/);
}
</script>

<template>
    <AppShell title="Requests" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><h1>Requests</h1><p class="muted request-intro">Find a film or series and see where your requests stand.</p></div>
            <div v-if="catalogEnabled" class="surface request-allowance">
                <template v-if="canSubmit">
                    <strong>{{ remaining === null ? 'Unlimited' : remaining }}</strong>
                    <span class="muted">{{ remaining === null ? 'requests' : 'remaining this week' }}</span>
                </template>
                <span v-else class="muted">Activate media access to send requests.</span>
            </div>
        </header>
        <RequestAccess v-if="requestAccess" :access="requestAccess" :settings-url="urls.requestSettings">
            <div class="row-actions">
                <button v-if="enableOwnUrl" type="button" class="button primary" :disabled="selfPermission.processing"
                    @click="selfPermission.post(enableOwnUrl, { onSuccess: loadSections })">Enable requests for my account</button>
                <Link v-if="ownAdminUrl" class="button secondary" :href="ownAdminUrl">Edit my request permission</Link>
                <Link class="text-link" :href="urls.access">Check my media access</Link>
                <Link v-if="!ownAdminUrl" class="text-link" :href="urls.help">Get help</Link>
            </div>
        </RequestAccess>
        <section v-if="catalogEnabled" class="surface section" aria-labelledby="catalog-heading">
            <h2 id="catalog-heading"><Search :size="19" /> Search the catalogue</h2>
            <div v-if="contentTypes.length > 1" class="form-grid request-filters">
                <label for="request-type">Content type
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
            <p v-if="searchError" class="request-message request-error" role="alert">{{ searchError }}</p>
        </section>

        <section v-if="catalogEnabled && search" class="surface section" aria-labelledby="results-heading">
            <h2 id="results-heading">Results for “{{ search }}”</h2>
            <p v-if="playbackLoading" class="muted" role="status">Checking your playback links…</p>
            <p v-else-if="playbackError" class="muted" role="status">{{ playbackError }}</p>
            <p v-if="catalogLoading" class="muted" role="status">Searching…</p>
            <div v-else-if="catalogError || catalog?.error">
                <p class="request-error" role="alert">{{ catalogError || catalog.error }}</p>
                <button class="button secondary" type="button" @click="reloadSection('catalog')">Retry catalogue search</button>
            </div>
            <p v-else-if="catalog && !catalog.results.length" class="muted">No matching titles.</p>
            <div v-else-if="catalog" class="catalog-grid">
                <article v-for="title in catalog.results" :key="`${title.type}-${title.tmdb}`" class="catalog-card">
                    <div class="catalog-poster">
                        <Clapperboard :size="24" aria-hidden="true" />
                        <img v-if="title.poster" :key="title.poster" :src="title.poster" alt="" loading="lazy"
                            @error="$event.target.hidden = true">
                    </div>
                    <div><h3>{{ title.title }}</h3>
                        <p class="muted">{{ title.type === 'tv' ? 'Series' : 'Film' }}<template v-if="title.year"> · {{ title.year }}</template></p>
                    </div>
                    <ul v-if="watchLinks(title).length" class="catalog-destinations">
                        <li v-for="server in watchLinks(title)" :key="server.id">
                            <a class="text-link" :aria-label="`Watch ${title.title} on ${server.name}`"
                                :href="server.watch" target="_blank" rel="noopener noreferrer">Watch on {{ server.name }}</a>
                        </li>
                    </ul>
                    <span v-if="title.state !== 'none' && (title.state !== 'available' || !watchLinks(title).length)"
                        class="pill" :class="{ good: title.state === 'available' }">{{ requestState(title) }}</span>
                    <button v-if="requestable(title) && canSubmit && remaining !== 0 && !playbackLoading" class="button secondary"
                        type="button" :disabled="form.processing" :aria-label="`Request ${title.title}`" @click="startRequest(title)">
                        {{ direct && title.type === 'tv' ? 'Choose missing episodes' : 'Request' }}
                    </button>
                </article>
            </div>
        </section>

        <section class="surface section" aria-labelledby="history-heading">
            <div class="section-heading history-heading">
                <h2 id="history-heading" tabindex="-1"><Sparkles :size="19" /> My requests</h2>
                <label v-if="historyDestinations.length > 1" for="history-server">Filter by server
                    <select id="history-server" :value="historyServer" @change="filterHistory($event.target.value)">
                        <option value="all">All servers</option>
                        <option v-for="server in historyDestinations" :key="server.id" :value="server.id">{{ server.name }}</option>
                    </select>
                </label>
            </div>
            <p v-if="historyLoading" class="muted" role="status">Loading requests…</p>
            <div v-else-if="historyError">
                <p class="request-error" role="alert">{{ historyError }}</p>
                <button class="button secondary" type="button" @click="reloadSection('history')">Retry history</button>
            </div>
            <template v-else-if="history">
                <ul v-if="history?.length" class="request-history">
                    <li v-for="entry in history" :id="entry.anchor" :key="entry.key" :tabindex="entry.anchor ? -1 : undefined">
                        <div class="history-entry">
                            <div>
                                <h3>{{ entry.title }}<template v-if="entry.season != null"> · Season {{ entry.season }}</template></h3>
                                <p class="muted">{{ entry.server }}</p>
                            </div>
                            <div class="inline history-actions">
                                <span v-if="entry.readUrl" class="pill good"><Bell :size="14" /> New</span>
                                <span class="pill" :class="{ good: entry.status === 'available' || entry.status === 'partial_ready' }">{{ states[entry.status] ?? entry.status }}</span>
                            </div>
                        </div>
                        <div v-if="entry.cost != null" class="history-progress">
                            <template v-if="entry.canVerify">
                                <span v-if="entry.season != null">{{ entry.playable }} of {{ entry.cost }} episodes ready to watch</span>
                                <span v-if="entry.fulfilled > entry.playable" class="muted">{{ entry.fulfilled - entry.playable }} imported and waiting for library confirmation</span>
                                <progress v-if="entry.cost > 1" class="request-progress" :value="entry.playable" :max="entry.cost" :aria-label="entry.title + ' playback progress'"></progress>
                            </template>
                            <span v-else-if="entry.fulfilled" class="muted">{{ entry.fulfilled }} of {{ entry.cost }} imported · Check availability on {{ entry.server }}</span>
                            <span v-if="entry.refund">{{ entry.refund }} {{ entry.refund === 1 ? 'request' : 'requests' }} returned to your quota</span>
                            <span v-else-if="entry.deadline && ['queued', 'processing', 'partial_ready', 'imported'].includes(entry.status) && entry.fulfilled < entry.cost" class="muted">Deadline {{ entry.deadline }}</span>
                        </div>
                        <details v-if="entry.episodes?.length" class="episode-details">
                            <summary>Episode status</summary>
                            <ul class="lines">
                                <li v-for="episode in entry.episodes" :key="episode.number">
                                    <strong>Episode {{ episode.number }}</strong><span>{{ episodeStates[episode.status] }}</span>
                                </li>
                            </ul>
                        </details>
                        <div v-if="entry.watch || entry.open || entry.readUrl" class="inline">
                            <a v-if="entry.watch" class="button secondary" :href="entry.watchLink ?? entry.watch" target="_blank" rel="noopener noreferrer"><Play :size="16" /> Watch on {{ entry.server }}</a>
                            <a v-else-if="entry.open" class="button secondary" :href="entry.open" target="_blank" rel="noopener noreferrer">Open {{ entry.server }}</a>
                            <button v-if="entry.readUrl" class="button secondary" type="button"
                                @click="router.post(entry.readUrl, {}, { preserveScroll: true, onSuccess: loadSections })">Mark as seen</button>
                        </div>
                    </li>
                </ul>
                <p v-else class="muted">{{ historyServer === 'all' ? 'Your submitted requests will appear here.' : 'No requests for this server.' }}</p>
                <button v-if="history?.length >= historyLimit && historyLimit < 100" class="button secondary" type="button" @click="filterHistory(historyServer, historyLimit + 20)">Show older requests</button>
            </template>
        </section>
        <dialog ref="dialog" class="surface editor" aria-labelledby="request-confirmation" @close="closeRequest" @cancel="form.processing && $event.preventDefault()">
            <form v-if="selectedTitle" @submit.prevent="submitRequest(selectedTitle)">
                <h2 id="request-confirmation">{{ selectedTitle.title }}</h2>
                <p class="muted">{{ direct ? 'Shared media library' : 'Seerr' }}</p>
                <p v-if="!direct">
                    <strong>Uses 1 request</strong><template v-if="remaining !== null"> · {{ remaining }} remaining this week</template>
                    <template v-if="selectedTitle.type === 'tv'">. Sends the whole series to Seerr.</template>
                </p>
                <div v-else-if="quoteError">
                    <p class="request-error" role="alert">{{ quoteError }}</p>
                    <button class="button secondary" type="button" @click="loadQuote(selectedTitle)">Retry availability check</button>
                </div>
                <p v-else-if="!quote" class="muted" role="status">Checking availability…</p>
                <p v-else-if="!quote.seasons.length" class="muted">There is nothing to request. The title may already be available or in progress.</p>
                <template v-else>
                    <label v-if="selectedTitle.type === 'tv'">Season
                        <select v-model="selectedSeason" :disabled="form.processing || !!submitError">
                            <option v-for="season in quote.seasons" :key="season.number" :value="season.number">
                                Season {{ season.number }} · {{ season.cost }} {{ season.cost === 1 ? 'missing episode' : 'missing episodes' }}
                            </option>
                        </select>
                    </label>
                    <fieldset v-if="selectedTitle.type === 'tv' && season" class="episode-picker">
                        <legend>Episodes</legend>
                        <label v-for="episode in season.episodes" :key="episode">
                            <input v-model="selectedEpisodes" type="checkbox" :disabled="form.processing || !!submitError" :value="episode"> Episode {{ episode }}
                        </label>
                    </fieldset>
                    <p aria-live="polite"><strong>{{ cost ? `Uses ${cost} ${cost === 1 ? 'request' : 'requests'}` : 'Select episodes to continue' }}</strong><template v-if="remaining !== null"> · {{ remaining }} remaining this week</template></p>
                    <p v-if="remaining !== null && cost > remaining" class="request-error">Your remaining quota is too low for this request.</p>
                </template>
                <label v-if="canVerifyPlayback && mailEnabled && cost" class="inline request-email">
                    <input v-model="form.email" type="checkbox" :disabled="form.processing || !!submitError"> Email me when it’s ready to watch
                </label>
                <p v-if="error" class="request-error" role="alert">{{ error }}</p>
                <div v-if="submitError">
                    <p v-if="!submission" class="request-error" role="alert">{{ submitError }}</p>
                    <p v-if="verification === 'checking'" role="status">Checking whether the request was saved…</p>
                    <p v-else-if="submission" role="status">Clubarr saved your request. Status: {{ states[submission.status] ?? submission.status }}.</p>
                    <p v-else-if="verification === 'missing'" role="status">{{ direct
                        ? 'No matching request was found yet. You can retry the same submission.'
                        : 'Clubarr has no matching record yet. Check My requests before submitting again.' }}</p>
                    <p v-else-if="verification === 'unavailable'" role="status">Clubarr could not verify the request. Check the status again.</p>
                    <p v-if="submissionKey && !submission" class="muted">Reference: <code>{{ submissionKey }}</code></p>
                    <button v-if="!submission && verification !== 'checking'" class="button secondary" type="button" @click="verifySubmission">Check submission status</button>
                </div>
                <div class="dialog-actions">
                    <button class="button secondary" type="button" :disabled="form.processing" @click="dialog.close()">Close</button>
                    <button v-if="submission" class="button primary" type="button" @click="showSavedRequest">View saved request</button>
                    <button v-else-if="cost && (!submitError || (direct && verification === 'missing'))" class="button primary"
                        :disabled="form.processing || (remaining !== null && cost > remaining)">{{ submitError ? 'Retry request' : 'Send request' }}</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.catalog-grid { grid-template-columns: repeat(auto-fill, minmax(min(100%, 12rem), 1fr)); }
.catalog-destinations { display: grid; gap: .55rem; margin: 0; padding: 0; list-style: none; }
.catalog-destinations li { display: grid; gap: .3rem; padding-top: .5rem; border-top: 1px solid var(--line); }
.catalog-destinations .button { justify-self: start; white-space: normal; text-align: left; }
.request-progress { width: min(12rem, 100%); height: .4rem; accent-color: var(--accent); }
.history-heading { align-items: end; flex-wrap: wrap; }
.history-heading label { margin: 0; min-width: min(100%, 12rem); }
.request-history { list-style: none; margin: 0 0 .85rem; padding: 0; display: grid; gap: .75rem; }
.request-history > li { display: grid; gap: .65rem; border: 1px solid var(--line); border-radius: .75rem; padding: .85rem; }
.history-entry { display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: start; justify-content: space-between; }
.history-entry h3, .history-entry p { margin: 0; }
.history-progress { display: grid; gap: .25rem; }
.episode-details summary { cursor: pointer; color: var(--accent); }
.editor label.request-email { display: flex; align-items: center; justify-content: flex-start; gap: .55rem; }
.request-email input { width: auto; }
.request-allowance { display: flex; flex-wrap: wrap; align-items: baseline; gap: .45rem; padding: .65rem .85rem; }
.request-allowance strong { font-size: 1.3rem; line-height: 1; font-variant-numeric: tabular-nums; }
</style>
