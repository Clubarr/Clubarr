<script setup>
import { Deferred, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Play, Search, Sparkles } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import CatalogCard from '../components/CatalogCard.vue';
import CatalogGridSkeleton from '../components/CatalogGridSkeleton.vue';
import QuotaRing from '../components/QuotaRing.vue';
import RequestAccess from '../components/RequestAccess.vue';
import RequestHistoryItem from '../components/RequestHistoryItem.vue';
import Reveal from '../components/Reveal.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import TitleRail from '../components/member/TitleRail.vue';
import { mark, t, tc } from '../support/i18n.js';
import { focusFragment } from '../support/focusFragment.js';
import { requestStates as states } from '../support/requestStates.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, search: String,
    catalog: Object, history: Array, playback: [Object, Array], remaining: Number, quotaLimit: Number, canSubmit: Boolean, submitUrl: String, submissionUrl: String,
    target: Number, type: String, contentTypes: Array, canVerifyPlayback: Boolean, quoteUrl: String, requestTitleId: Number, requestTitleType: String,
    catalogEnabled: Boolean, mailEnabled: Boolean, historyDestinations: Array, historyServer: String, historyLimit: Number, requestAccess: Object, ownAdminUrl: String, enableOwnUrl: String, discover: Object,
});
// A popular title opens the search for it, where availability, earlier requests and the quota are checked.
function discoverLink(item) {
    const type = props.contentTypes?.some(option => (option.value ?? option) === item.type) ? item.type : props.type;
    const query = new URLSearchParams({ search: item.title, ...(type ? { type } : {}), ...(props.target ? { target: String(props.target) } : {}) });
    return `${props.urls.requests}?${query}#results-heading`;
}
const STATE_WORDS = { available: mark('On the server'), partial: mark('Partly available'), processing: mark('Coming'), requested: mark('Requested') };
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
const checkedTitles = ref({});
const selectedSeason = ref(null);
const selectedEpisodes = ref([]);
const dialog = ref(null);
const selectedTitle = ref(null);
const season = computed(() => quote.value?.seasons.find(entry => entry.number === selectedSeason.value));
const cost = computed(() => !selectedTitle.value ? null : !direct.value ? 1 :
    selectedTitle.value.type === 'tv' ? selectedEpisodes.value.length : season.value?.cost ?? null);
let quoteRequest;
const watchLinks = title => props.playback?.[title.tmdb] ?? [];
const availabilityMessages = {
    queued: 'Already requested · in progress',
    available: 'Imported into the shared library',
    aired_available: 'All aired episodes are in the shared library',
    playable: 'Already available to watch',
    not_aired: 'No aired episodes to request yet',
    unknown: 'Availability needs checking',
};
const seerrAvailabilityMessages = {
    processing: 'Already requested · in progress',
    requested: 'Already requested',
};
const titleKey = title => `${title.type}-${title.tmdb}`;
const availability = title => checkedTitles.value[titleKey(title)] ?? title;
const requestState = title => {
    const state = availability(title).state;
    if (watchLinks(title).length && (title.type === 'movie' || state === 'available' || state === 'playable')) return '';
    return (direct.value ? availabilityMessages[state] : seerrAvailabilityMessages[state]) ?? states[state];
};
const requestable = title => (availability(title).state === 'none'
    || (direct.value && ['partial', 'unknown'].includes(availability(title).state)))
    && (title.type !== 'movie' || !watchLinks(title).length);
const requestLabel = title => direct.value && availability(title).state === 'unknown' ? 'Check availability'
    : direct.value && title.type === 'tv' ? 'Choose missing episodes' : 'Request';
watch(() => props.catalog, () => { checkedTitles.value = {}; });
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
        if (typeof data.state === 'string') checkedTitles.value[titleKey(title)] = data;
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
            if (direct.value) loadQuote(title);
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
        <Reveal>
            <header class="requests-header surface">
                <div class="requests-intro">
                    <p class="eyebrow">Requests</p>
                    <h1>Ask for a title</h1>
                    <p class="muted">Find a film or series and see where your requests stand.</p>
                </div>
                <div v-if="catalogEnabled" class="requests-allowance">
                    <QuotaRing v-if="canSubmit" :remaining="remaining" :limit="quotaLimit ?? 0" />
                    <p v-else class="muted">Activate media access to send requests.</p>
                </div>
            </header>
        </Reveal>
        <RequestAccess v-if="requestAccess" :access="requestAccess" :settings-url="urls.requestSettings">
            <div class="row-actions">
                <button v-if="enableOwnUrl" type="button" class="button primary" :disabled="selfPermission.processing"
                    @click="selfPermission.post(enableOwnUrl, { onSuccess: loadSections })">Enable requests for my account</button>
                <Link v-if="ownAdminUrl" class="button secondary" :href="ownAdminUrl">Edit my request permission</Link>
                <Link class="text-link" :href="urls.access">Check my media access</Link>
                <Link v-if="!ownAdminUrl" class="text-link" :href="urls.help">Get help</Link>
            </div>
        </RequestAccess>
        <Deferred v-if="discover !== null && !search" data="discover">
            <template #fallback><MxSkeleton :posters="6" :label="t('Loading popular titles…')" /></template>
            <MxSection v-if="discover?.popular.items.length" id="discover-popular" :title="discover.popular.source === 'seerr' ? t('Popular right now') : t('Popular in the club')"
                :intro="discover.popular.source === 'seerr' ? t('Choose a title to see if it is here already, or to request it.') : t('What members asked for in the last :days days. Choose one to see where it stands.', { days: 90 })">
                <TitleRail :label="t('Popular titles')" :items="discover.popular.items.map(item => ({
                    key: `${item.type}-${item.tmdb}`, title: item.title, poster: item.poster, href: discoverLink(item),
                    detail: item.members ? tc('{1} :count member asked|[2,*] :count members asked', item.members) : (STATE_WORDS[item.state] ? t(STATE_WORDS[item.state]) : item.year),
                }))" />
            </MxSection>
            <MxSection v-if="discover?.upcoming.length" id="discover-upcoming" :title="t('Coming soon')" :intro="t('Already on the way to the servers in the next two weeks: no need to request these.')">
                <TitleRail :label="t('Coming soon')" :items="discover.upcoming.map(item => ({ ...item, detail: [item.date, item.detail].filter(Boolean).join(' · ') }))" />
            </MxSection>
        </Deferred>
        <Reveal v-if="catalogEnabled">
            <section class="surface section" aria-labelledby="catalog-heading">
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
        </Reveal>

        <Reveal v-if="catalogEnabled && search">
            <section class="surface section" aria-labelledby="results-heading">
            <h2 id="results-heading">Results for “{{ search }}”</h2>
            <p v-if="playbackLoading" class="muted" role="status">Checking your playback links…</p>
            <div v-else-if="playbackError">
                <p class="muted" role="status">{{ playbackError }}</p>
                <button class="button secondary" type="button" @click="reloadSection('playback')">Retry playback check</button>
            </div>
            <CatalogGridSkeleton v-if="catalogLoading" />
            <div v-else-if="catalogError || catalog?.error">
                <p class="request-error" role="alert">{{ catalogError || catalog.error }}</p>
                <button class="button secondary" type="button" @click="reloadSection('catalog')">Retry catalogue search</button>
            </div>
            <p v-else-if="catalog && !catalog.results.length" class="muted">No matching titles.</p>
            <div v-else-if="catalog" class="catalog-grid">
                <CatalogCard
                    v-for="title in catalog.results" :key="titleKey(title)"
                    :title="title"
                    :label="title.type === 'tv' ? 'Series' : 'Film'"
                    :state="requestState(title)"
                    :state-good="['available', 'aired_available', 'playable'].includes(availability(title).state)"
                    :show-state="!!requestState(title)"
                    :in-progress="availability(title).inProgress && availability(title).state !== 'queued'"
                    :watch-links="watchLinks(title)"
                    :can-request="requestable(title) && canSubmit && remaining !== 0 && !playbackLoading"
                    :request-label="requestLabel(title)"
                    :busy="form.processing"
                    @request="startRequest(title)"
                />
            </div>
            </section>
        </Reveal>

        <Reveal>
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
            <div v-if="historyLoading" class="history-skeleton" role="status" aria-label="Loading requests">
                <i v-for="n in 3" :key="n"></i>
            </div>
            <div v-else-if="historyError">
                <p class="request-error" role="alert">{{ historyError }}</p>
                <button class="button secondary" type="button" @click="reloadSection('history')">Retry history</button>
            </div>
            <template v-else-if="history">
                <ul v-if="history?.length" class="request-history">
                    <RequestHistoryItem
                        v-for="entry in history" :key="entry.key" :entry="entry"
                        @read="router.post($event.readUrl, {}, { preserveScroll: true, onSuccess: loadSections })"
                    />
                </ul>
                <p v-else class="muted">{{ historyServer === 'all' ? 'Your submitted requests will appear here.' : 'No requests for this server.' }}</p>
                <button v-if="history?.length >= historyLimit && historyLimit < 100" class="button secondary" type="button" @click="filterHistory(historyServer, historyLimit + 20)">Show older requests</button>
            </template>
            </section>
        </Reveal>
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
                <p v-else-if="!quote.seasons.length" class="muted" role="status">{{ availabilityMessages[quote.state] ?? 'No titles or episodes left to request.' }}</p>
                <template v-else>
                    <p v-if="quote.inProgress" class="muted">Episodes already requested are excluded from this selection.</p>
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
.requests-header {
    position: relative; overflow: hidden; isolation: isolate;
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1.25rem;
    padding: clamp(1.25rem, 3vw, 2rem); border-radius: 1.1rem;
    border-color: color-mix(in srgb, var(--accent) 22%, var(--line));
}
.requests-header::before {
    content: ""; position: absolute; inset: -40% -10% auto auto; width: 24rem; height: 16rem; z-index: -1;
    background: radial-gradient(50% 60% at 70% 30%, color-mix(in srgb, var(--accent) 48%, transparent), transparent 70%);
    filter: blur(48px);
}
.requests-intro { display: grid; gap: .3rem; min-width: 0; }
.requests-intro h1 { font-size: clamp(1.9rem, 4vw, 2.9rem); }
.requests-intro p { margin: 0; }
.requests-intro .eyebrow { margin: 0; }
.requests-allowance { min-width: min(100%, 15rem); }
.requests-allowance :deep(.quota) { margin-bottom: 0; }

.catalog-grid { display: grid; gap: .9rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 11rem), 1fr)); }

.history-heading { align-items: end; flex-wrap: wrap; }
.history-heading label { margin: 0; min-width: min(100%, 12rem); }
.request-history { list-style: none; margin: 0 0 .85rem; padding: 0; display: grid; gap: .75rem; }

.history-skeleton { display: grid; gap: .75rem; }
.history-skeleton i {
    display: block; height: 5.2rem; border-radius: .85rem; position: relative; overflow: hidden;
    background: color-mix(in srgb, var(--base), white 6%);
}
.history-skeleton i::after {
    content: ""; position: absolute; inset: 0; transform: translateX(-100%);
    background: linear-gradient(90deg, transparent, color-mix(in srgb, var(--foreground) 7%, transparent), transparent);
    animation: sweep 1.5s infinite;
}
@keyframes sweep { to { transform: translateX(100%); } }

.editor label.request-email { display: flex; align-items: center; justify-content: flex-start; gap: .55rem; }
.request-email input { width: auto; }
.editor::backdrop { background: rgba(0, 0, 0, .62); backdrop-filter: blur(3px); }
.editor[open] { animation: dialog-in .32s cubic-bezier(.16, 1, .3, 1); }
@keyframes dialog-in { from { opacity: 0; transform: translateY(10px) scale(.985); } }

@media (prefers-reduced-motion: reduce) {
    .history-skeleton i::after { animation: none; }
    .editor[open] { animation: none; }
}
</style>
