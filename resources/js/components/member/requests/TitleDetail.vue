<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { t, tc } from '../../../support/i18n.js';
import { inlineFailure } from '../../../support/inlineFailure.js';
import { catalogueIdKind, emptyMessage, titleKey } from '../../../support/requestAvailability.js';
import { requestDraft, sameRequestDraft } from '../../../support/requestBuilder.js';
import { requestStatus } from '../../../support/requestStatus.js';
import MxDialog from '../MxDialog.vue';
import MxNotice from '../MxNotice.vue';
import TitleFacts from './TitleFacts.vue';

// A title opened from a rail, a search result or the member's requests: its details,
// and the request itself (availability check, season and episodes, cost, sending, checking it was saved).
// title: { type, tmdb, title }; null keeps the dialog closed. mode: 'details' or 'request'.
const props = defineProps({
    title: Object, mode: { type: String, default: 'details' }, direct: Boolean, target: Number, destinationName: String, search: String,
    titleUrl: String, quoteUrl: String, submitUrl: String, submissionUrl: String,
    remaining: { type: Number, default: null }, canSubmit: Boolean, canVerifyPlayback: Boolean, mailEnabled: Boolean,
    watchLinks: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'checked', 'submitted', 'saved']);

const formId = useId();
const panel = ref(null);
const view = ref('details');

// Details
const detail = ref(null);
const detailLoading = ref(false);
const detailError = ref('');
let detailRequest;

async function loadDetail() {
    const title = props.title;
    if (!title || !props.titleUrl) return;
    detailRequest?.abort();
    const request = new AbortController();
    detailRequest = request;
    detail.value = null;
    detailError.value = '';
    detailLoading.value = true;
    try {
        const url = new URL(props.titleUrl.replace('TITLE_TYPE', encodeURIComponent(title.type)).replace('TITLE_ID', String(title.tmdb)), window.location.origin);
        url.searchParams.set('idKind', title.idKind ?? catalogueIdKind(title.type, props.direct));
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (request.signal.aborted) return;
        if (response.status === 409) throw new Error(t('The request catalogue has changed. Reload the page and search for this title again.'));
        if (response.status === 404) throw new Error(t('We could not find this title.'));
        if (!response.ok) throw new Error(t('Could not load the details. Try again in a moment. (HTTP :status)', { status: response.status }));
        const data = await response.json();
        if (request.signal.aborted) return;
        if (!data?.title) throw new Error(typeof data?.error === 'string' && data.error ? data.error : t('Could not load the details. Try again in a moment.'));
        detail.value = data.title;
    } catch (error) {
        if (!request.signal.aborted) {
            detailError.value = error instanceof Error && !(error instanceof SyntaxError) && !(error instanceof TypeError)
                ? error.message : t('Could not load the details. Check your connection and try again.');
        }
    } finally {
        if (detailRequest === request) detailLoading.value = false;
    }
}

// The request
const form = useForm({ type: '', tmdb: 0, search: '', target: 0, season: null, cost: null, episodes: null, email: false, submission_key: null });
const error = computed(() => Object.values(form.errors)[0]);
const quote = ref(null);
const review = ref(null);
const quoteContext = ref(null);
const contextKey = computed(() => JSON.stringify([props.direct, props.target, props.title?.type, props.title?.tmdb, props.title?.idKind]));
const quoteError = ref('');
const selectedSeason = ref(null);
const selectedEpisodes = ref([]);
const submitError = ref('');
const submission = ref(null);
const verification = ref('');
let submissionKey = null;
let quoteRequest;
const season = computed(() => quote.value?.seasons.find(entry => entry.number === selectedSeason.value));
const cost = computed(() => !props.title ? null : !props.direct ? 1 :
    props.title.type === 'tv' ? selectedEpisodes.value.length : season.value?.cost ?? null);
watch(season, value => { selectedEpisodes.value = [...(value?.episodes ?? [])]; });
const draft = computed(() => requestDraft({
    title: props.title, direct: props.direct, target: props.target ?? 0, season: selectedSeason.value,
    episodes: selectedEpisodes.value, quote: quoteContext.value === contextKey.value ? quote.value : null,
    remaining: props.remaining, canSubmit: props.canSubmit, email: props.canVerifyPlayback && props.mailEnabled && form.email,
}));
const reviewed = computed(() => sameRequestDraft(review.value, draft.value));
watch(draft, value => { if (!sameRequestDraft(review.value, value)) review.value = null; });

function startRequest() {
    view.value = 'request';
    review.value = null;
    submissionKey = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
    submission.value = null;
    verification.value = '';
    submitError.value = '';
    form.clearErrors();
    form.email = false;
    if (props.direct) loadQuote();
    focusPanel();
}

async function focusPanel() {
    await nextTick();
    panel.value?.focus();
}

async function loadQuote() {
    const title = props.title;
    if (!title) return;
    review.value = null;
    quote.value = null;
    quoteContext.value = null;
    quoteError.value = '';
    selectedSeason.value = null;
    quoteRequest?.abort();
    const request = new AbortController();
    quoteRequest = request;
    const context = contextKey.value;
    try {
        const url = new URL(props.quoteUrl, window.location.origin);
        url.search = new URLSearchParams({ target: props.target, type: title.type, tmdb: title.tmdb });
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok) {
            const data = await response.json().catch(() => null);
            if (request.signal.aborted) return;
            throw new Error(response.status === 409 && typeof data?.message === 'string'
                ? data.message : t('Availability check failed (HTTP :status).', { status: response.status }));
        }
        const data = await response.json();
        if (request.signal.aborted || context !== contextKey.value) return;
        if (!Array.isArray(data.seasons)) throw new Error(t('Invalid availability response.'));
        quoteContext.value = context;
        quote.value = data;
        if (typeof data.state === 'string') emit('checked', titleKey(title), data);
        selectedSeason.value = data.seasons[0]?.number ?? null;
    } catch (failure) {
        if (!request.signal.aborted) {
            quoteError.value = failure instanceof Error && !(failure instanceof SyntaxError) && !(failure instanceof TypeError)
                ? failure.message : t('Availability could not be checked. Try again.');
        }
    }
}

async function verifySubmission() {
    const key = submissionKey;
    if (!key || verification.value === 'checking') return;
    verification.value = 'checking';
    try {
        const response = await fetch(props.submissionUrl.replace('SUBMISSION_KEY', key), { headers: { Accept: 'application/json' }, cache: 'no-store' });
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
    inlineFailure(t('Request submission failed.'), submitError)(response);
    verifySubmission();
    return false;
}

function submitRequest() {
    const title = props.title;
    if (!title || form.processing || submission.value || (submitError.value && (!props.direct || verification.value !== 'missing'))) return;
    if (!submitError.value) {
        if (!draft.value) return;
        if (!reviewed.value) {
            review.value = draft.value;
            focusPanel();
            return;
        }
        const approved = review.value;
        form.type = approved.type;
        form.tmdb = approved.tmdb;
        form.search = props.search;
        form.target = approved.target;
        form.season = approved.season;
        form.cost = approved.direct ? approved.cost : null;
        form.episodes = approved.episodes;
        form.email = approved.email;
        form.submission_key = submissionKey;
    }
    form.post(props.submitUrl, {
        preserveScroll: true,
        onHttpException: handleSubmissionError,
        onNetworkError: handleSubmissionError,
        onError: () => {
            submitError.value = '';
            verification.value = '';
            review.value = null;
            if (props.direct) loadQuote();
            emit('submitted');
        },
        onSuccess: () => {
            emit('submitted');
            emit('close');
        },
    });
}

function showSaved() {
    emit('saved', submission.value.anchor);
}

function reset() {
    detailRequest?.abort();
    quoteRequest?.abort();
    detail.value = null;
    detailError.value = '';
    detailLoading.value = false;
    quote.value = null;
    quoteContext.value = null;
    review.value = null;
    quoteError.value = '';
    submissionKey = null;
    submission.value = null;
    submitError.value = '';
    verification.value = '';
    view.value = 'details';
}

watch(() => props.title, title => {
    reset();
    if (!title) return;
    if (props.mode === 'request') startRequest();
    else loadDetail();
}, { immediate: true });
watch(() => [props.direct, props.target], () => {
    if (view.value !== 'request' || !props.title || form.processing || submitError.value) return;
    review.value = null;
    quoteRequest?.abort();
    if (props.direct) loadQuote();
});
onBeforeUnmount(reset);

// Escape and the Close button both land here; nothing closes while a request is being sent.
function close() {
    if (form.processing) return;
    emit('close');
}
function backToDetails() {
    quoteRequest?.abort();
    review.value = null;
    view.value = 'details';
    if (!detail.value && !detailLoading.value) loadDetail();
    focusPanel();
}
const checking = computed(() => !!props.title && view.value === 'request' && props.direct && !quote.value && !quoteError.value);
const blockedByQuota = computed(() => props.remaining !== null && cost.value > props.remaining);
const sendable = computed(() => submitError.value ? props.direct && verification.value === 'missing' : !!draft.value);
</script>

<template>
    <MxDialog :open="!!title" :title="detail?.name ?? title?.title ?? ''" @close="close">
        <div v-if="title" ref="panel" class="panel" tabindex="-1">
            <TitleFacts v-if="view === 'details'" :detail="detail" :loading="detailLoading" :error="detailError" :watch-links="watchLinks"
                :can-submit="canSubmit" :remaining="remaining" :direct="direct" @retry="loadDetail" @request="startRequest" />

            <form v-else :id="formId" class="request" @submit.prevent="submitRequest">
                <div class="builder-steps" :aria-label="t('Request steps')">
                    <span :aria-current="!reviewed ? 'step' : undefined">1. {{ t('Choose content') }}</span>
                    <span :aria-current="reviewed ? 'step' : undefined">2. {{ t('Review request') }}</span>
                </div>
                <p class="mx-hint">{{ direct ? destinationName || t('Shared media library') : 'Seerr' }}</p>
                <p v-if="!direct">
                    <strong>{{ t('Uses 1 request') }}</strong><template v-if="remaining !== null"> · {{ t(':count remaining this week', { count: remaining }) }}</template>
                    <template v-if="title.type === 'tv'">. {{ t('Sends the whole series to Seerr.') }}</template>
                </p>
                <MxNotice v-else-if="quoteError" tone="fail" :title="quoteError">
                    <template #actions><button class="mx-btn mx-btn-small" type="button" @click="loadQuote">{{ t('Retry availability check') }}</button></template>
                </MxNotice>
                <p v-else-if="checking" class="mx-hint" role="status">{{ t('Checking availability…') }}</p>
                <p v-else-if="!quote.seasons.length" class="mx-hint" role="status">{{ t(emptyMessage(quote.state)) }}</p>
                <template v-else>
                    <p v-if="quote.inProgress" class="mx-hint">{{ t('Episodes already requested are excluded from this selection.') }}</p>
                    <label v-if="title.type === 'tv'" class="mx-field"><span>{{ t('Season') }}</span>
                        <select v-model="selectedSeason" :disabled="form.processing || !!submitError">
                            <option v-for="entry in quote.seasons" :key="entry.number" :value="entry.number">
                                {{ tc('{1} Season :number · :count missing episode|[2,*] Season :number · :count missing episodes', entry.cost, { number: entry.number }) }}
                            </option>
                        </select>
                    </label>
                    <div v-if="title.type === 'tv' && season" class="builder-actions">
                        <button class="mx-btn mx-btn-small" type="button" :disabled="form.processing || !!submitError" @click="selectedEpisodes = [...season.episodes]">{{ t('Select all missing episodes') }}</button>
                        <button class="mx-btn mx-btn-small" type="button" :disabled="form.processing || !!submitError" @click="selectedEpisodes = []">{{ t('Clear selection') }}</button>
                    </div>
                    <fieldset v-if="title.type === 'tv' && season" class="episodes">
                        <legend>{{ t('Episodes') }}</legend>
                        <label v-for="episode in season.episodes" :key="episode" class="mx-toggle-line">
                            <input v-model="selectedEpisodes" type="checkbox" :disabled="form.processing || !!submitError" :value="episode"> {{ t('Episode :number', { number: episode }) }}
                        </label>
                    </fieldset>
                    <p aria-live="polite"><strong>{{ cost ? tc('{1} Uses 1 request|[2,*] Uses :count requests', cost) : t('Select episodes to continue') }}</strong><template v-if="remaining !== null"> · {{ t(':count remaining this week', { count: remaining }) }}</template></p>
                </template>
                <p v-if="blockedByQuota" class="mx-error" role="alert">{{ t('Your remaining quota is too low for this request.') }}</p>
                <p v-if="!canSubmit" class="mx-error" role="alert">{{ t('Activate media access to send requests.') }}</p>
                <label v-if="canVerifyPlayback && mailEnabled && cost" class="mx-toggle-line">
                    <input v-model="form.email" type="checkbox" :disabled="form.processing || !!submitError"> {{ t('Email me when it’s ready to watch') }}
                </label>
                <section v-if="reviewed && !submitError" class="builder-review" aria-live="polite">
                    <h3>{{ t('Review request') }}</h3>
                    <strong>{{ quote?.title || detail?.name || title.title }}</strong>
                    <p v-if="review.direct && review.type === 'tv'">{{ t('Season') }} {{ review.season }} · {{ t('Episodes') }}: {{ review.episodes.join(', ') }}</p>
                    <p v-else-if="!review.direct && review.type === 'tv'">{{ t('Sends the whole series to Seerr.') }}</p>
                    <p>{{ tc('{1} Uses 1 request|[2,*] Uses :count requests', review.cost) }} · {{ review.remainingAfter === null ? t('No weekly limit') : t(':count remaining after this request', { count: review.remainingAfter }) }}</p>
                    <p v-if="review.email">{{ t('Email me when it’s ready to watch') }}</p>
                    <p class="mx-hint">{{ t('Availability, access and quota are checked again when you send.') }}</p>
                </section>
                <p v-if="error" class="mx-error" role="alert">{{ error }}</p>
                <div v-if="submitError" class="verify">
                    <p v-if="!submission" class="mx-error" role="alert">{{ submitError }}</p>
                    <p v-if="verification === 'checking'" role="status">{{ t('Checking whether the request was saved…') }}</p>
                    <p v-else-if="submission" role="status">{{ t('Clubarr saved your request. Status: :status.', { status: requestStatus(submission.status).label }) }}</p>
                    <p v-else-if="verification === 'missing'" role="status">{{ direct
                        ? t('No matching request was found yet. You can retry the same submission.')
                        : t('Clubarr has no matching record yet. Check My requests before submitting again.') }}</p>
                    <p v-else-if="verification === 'unavailable'" role="status">{{ t('Clubarr could not verify the request. Check the status again.') }}</p>
                    <p v-if="!submission" class="mx-hint">{{ t('Reference') }}: <code>{{ submissionKey }}</code></p>
                    <button v-if="!submission && verification !== 'checking'" class="mx-btn mx-btn-small" type="button" @click="verifySubmission">{{ t('Check submission status') }}</button>
                </div>
            </form>
        </div>
        <template #actions>
            <button v-if="view === 'request' && !submission && !form.processing && !submitError" class="mx-btn mx-btn-quiet" type="button" @click="backToDetails">{{ t('Back to details') }}</button>
            <button class="mx-btn" type="button" :disabled="form.processing" @click="close">{{ t('Close') }}</button>
            <template v-if="view === 'request'">
                <button v-if="submission" class="mx-btn mx-btn-primary" type="button" @click="showSaved">{{ t('View saved request') }}</button>
                <button v-else-if="sendable" class="mx-btn mx-btn-primary" :form="formId" :disabled="form.processing || blockedByQuota">{{ submitError ? t('Retry request') : reviewed ? t('Send request') : t('Review request') }}</button>
            </template>
        </template>
    </MxDialog>
</template>

<style scoped>
.panel { display: grid; gap: 1rem; outline: none; }
.request { display: grid; gap: .85rem; }
.request p { margin: 0; }
.episodes { display: grid; gap: .25rem; margin: 0; padding: .6rem .8rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); max-height: 12rem; overflow: auto; }
.episodes legend { padding: 0 .3rem; font-weight: 600; font-size: .875rem; }
.mx-toggle-line { display: flex; align-items: center; gap: .55rem; min-height: 1.75rem; }
.mx-toggle-line input { width: 1.1rem; height: 1.1rem; }
.verify { display: grid; gap: .5rem; justify-items: start; }
.builder-steps, .builder-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
.builder-steps span { padding: .35rem .65rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); }
.builder-steps span[aria-current] { font-weight: 700; border-color: currentColor; }
.builder-review { display: grid; gap: .5rem; padding: .85rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); overflow-wrap: anywhere; }
.builder-review h3 { margin: 0; }
</style>
