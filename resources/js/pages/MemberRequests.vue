<script setup>
import { Deferred, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import TitleRail from '../components/member/TitleRail.vue';
import RequestAccess from '../components/RequestAccess.vue';
import DiscoverRails from '../components/member/requests/DiscoverRails.vue';
import MyRequests from '../components/member/requests/MyRequests.vue';
import QuotaSummary from '../components/member/requests/QuotaSummary.vue';
import SearchPanel from '../components/member/requests/SearchPanel.vue';
import TitleDetail from '../components/member/requests/TitleDetail.vue';
import { focusFragment } from '../support/focusFragment.js';
import { mark, t } from '../support/i18n.js';
import { portalVisible, recommendationItems } from '../support/memberPortalV3.js';
import { inlineFailure } from '../support/inlineFailure.js';
import { catalogueAction, catalogueIdKind, requestable, watchLinks } from '../support/requestAvailability.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, search: String,
    catalog: Object, history: Array, playback: [Object, Array], remaining: Number, quotaLimit: Number, canSubmit: Boolean, submitUrl: String, submissionUrl: String,
    target: Number, targets: [Array, Object], type: String, contentTypes: Array, canVerifyPlayback: Boolean, quoteUrl: String, titleUrl: String, requestTitleId: Number, requestTitleType: String,
    catalogEnabled: Boolean, hasActiveAccess: Boolean, mailEnabled: Boolean, historyDestinations: Array, historyServer: String, historyLimit: Number, requestAccess: Object, ownAdminUrl: String, enableOwnUrl: String, discover: Object, recommendations: Array, browse: Object,
});
// A title that cannot be opened by number searches for it instead, where availability, earlier requests and the quota are checked.
function searchLink(item) {
    const query = new URLSearchParams({ search: item.title, type: item.type });
    if (props.target > 0) query.set('target', String(props.target));
    if (props.historyServer && props.historyServer !== 'all') query.set('historyServer', props.historyServer);
    if (props.historyLimit > 20) query.set('historyLimit', String(props.historyLimit));
    return `${props.urls.requests}?${query}#results-title`;
}
const page = usePage();
const recommendationLibrary = computed(() => props.hasActiveAccess && portalVisible(props.site?.portal, 'library') ? props.urls.find : null);
const accessMessage = computed(() => ({
    no_access: t('Set up access to a media server to search its libraries.'),
    inactive: t('Membership is inactive'),
    not_allowed: t('Not enabled for this account'),
    no_destination: t('No request destination available'),
    quota_exhausted: t('No requests remaining'),
})[props.requestAccess?.state] ?? t('Activate media access to send requests.'));
const selfPermission = useForm({ seerr_access: true, override_access: true, return_to_requests: true });
const searching = ref(false);
const catalogLoading = ref(false);
const historyLoading = ref(false);
const playbackLoading = ref(false);
const searchError = ref('');
const catalogError = ref('');
const historyError = ref('');
const playbackError = ref('');
const direct = computed(() => props.target > 0);
const destinationName = computed(() => Object.values(props.targets ?? {}).find(item => item.id === props.target)?.name ?? '');
const catalogueContext = computed(() => ({ enabled: props.catalogEnabled, direct: direct.value, types: props.contentTypes ?? [], type: props.type }));
const checkedTitles = ref({});
// The title open in the dialog, and whether it opens on its details or on the request.
const selected = ref(null);
const mode = ref('details');
const context = () => ({ direct: direct.value, playback: props.playback, checked: checkedTitles.value });
const openTitle = (title, as = 'details') => {
    const item = { ...title, idKind: title.idKind ?? catalogueIdKind(title.type, direct.value) };
    const action = catalogueAction(item, catalogueContext.value);
    if (action === 'search') { router.get(searchLink(item)); return; }
    if (action !== 'details') return;
    mode.value = as;
    selected.value = { type: item.type, tmdb: item.tmdb, idKind: item.idKind, title: item.title };
};
const openEntry = entry => { if (catalogueAction(entry, catalogueContext.value) === 'details') openTitle(entry); };
const selectedLinks = computed(() => (selected.value && (!direct.value || selected.value.type === props.type) ? watchLinks(selected.value, context()) : []));
function checked(key, data) { checkedTitles.value[key] = data; }

watch(() => props.catalog, () => { checkedTitles.value = {}; });
let openedWish = false;
watch(() => [props.catalog, props.playback, playbackError.value], () => {
    loadPlayback();
    if (openedWish || !props.requestTitleId || !props.canSubmit || props.remaining === 0
        || (props.canVerifyPlayback && props.playback === undefined && !playbackError.value)) return;
    const match = props.catalog?.results.find(title => title.tmdb === props.requestTitleId && title.type === props.requestTitleType && requestable(title, context()));
    if (match) {
        openedWish = true;
        openTitle(match, 'request');
    }
});

watch([() => props.history, historyLoading], async ([history, loading]) => {
    if (!history || loading) return;
    await nextTick();
    focusFragment(/^request-\d+$/);
});

const sections = {
    catalog: { loading: catalogLoading, error: catalogError, message: mark('Catalogue search failed.') },
    history: { loading: historyLoading, error: historyError, message: mark('Could not load your request history.') },
    playback: { loading: playbackLoading, error: playbackError, message: mark('Playback links could not be checked.') },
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
            return inlineFailure(t(message), target)(response);
        },
        onNetworkError: inlineFailure(t(message), target),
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
        onHttpException: inlineFailure(t('Could not load your request history.'), historyError),
        onNetworkError: inlineFailure(t('Could not load your request history.'), historyError),
    });
}

function searchCatalog({ query, type = props.type }) {
    router.get(props.urls.requests, { target: props.target, type, search: query.trim() || undefined,
        historyServer: props.historyServer === 'all' ? undefined : props.historyServer, historyLimit: props.historyLimit > 20 ? props.historyLimit : undefined }, {
        preserveState: true,
        replace: true,
        onStart: () => { searching.value = true; searchError.value = ''; },
        onSuccess: loadSections,
        onHttpException: inlineFailure(t('Catalogue search failed.'), searchError),
        onNetworkError: inlineFailure(t('Catalogue search failed. Check your connection and try again.'), searchError),
        onFinish: () => { searching.value = false; },
    });
}

function showSavedRequest(anchor) {
    selected.value = null;
    window.location.hash = anchor;
    sections.history.cancel?.();
    reloadSection('history', ['remaining']);
    focusFragment(/^(history-heading|request-\d+)$/);
}
</script>

<template>
    <AppShell :title="t('Discover')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('Discover') }}</h1>
                <p>{{ t('Find a film or series and see where your requests stand.') }}</p>
                <QuotaSummary v-if="catalogEnabled && canSubmit" class="discover-quota" :remaining="remaining" :limit="quotaLimit" />
                <p v-else-if="catalogEnabled" class="mx-hint">{{ t('Activate media access to send requests.') }}</p>
            </div>
            <div class="mx-head-actions">
                <a class="mx-btn" href="#history-heading">{{ t('My requests') }}</a>
                <Link v-if="hasActiveAccess && urls.find && site?.portal?.library !== false" class="mx-btn" :href="urls.find">{{ t('Library') }}</Link>
            </div>
        </header>
        <MxNotice v-if="requestAccess" class="discover-access-notice" tone="info" :title="t('Request access')">
            <p>{{ accessMessage }}</p>
            <template #actions>
                <Link class="mx-btn mx-btn-primary" :href="urls.access">{{ t('Check my media access') }}</Link>
                <Link v-if="urls.help" class="mx-btn" :href="urls.help">{{ t('Get help') }}</Link>
            </template>
        </MxNotice>
        <details v-if="requestAccess && (enableOwnUrl || ownAdminUrl || urls.requestSettings)" class="discover-admin mx-card">
            <summary>{{ t('Request settings') }}</summary>
            <RequestAccess class="member-request-access" :access="requestAccess">
                <div class="member-request-actions">
                    <button v-if="enableOwnUrl" type="button" class="mx-btn mx-btn-primary" :disabled="selfPermission.processing"
                        @click="selfPermission.post(enableOwnUrl, { onSuccess: loadSections })">{{ t('Enable requests for my account') }}</button>
                    <Link v-if="ownAdminUrl" class="mx-btn" :href="ownAdminUrl">{{ t('Edit my request permission') }}</Link>
                    <Link v-if="urls.requestSettings" class="mx-btn" :href="urls.requestSettings">{{ t('Request settings') }}</Link>
                </div>
            </RequestAccess>
        </details>

        <SearchPanel v-if="catalogEnabled" :search="search" :type="type" :target="target" :content-types="contentTypes" :direct="direct"
            :searching="searching" :search-error="searchError" :created="page.flash.requestCreated"
            :catalog="catalog" :catalog-loading="catalogLoading" :catalog-error="catalogError"
            :playback="playback" :playback-loading="playbackLoading" :playback-error="playbackError" :checked="checkedTitles"
            :can-request="canSubmit && remaining !== 0" :busy="!!selected"
            @search="searchCatalog" @retry-catalog="reloadSection('catalog')" @retry-playback="reloadSection('playback')"
            @details="openTitle($event)" @request="openTitle($event, 'request')" />

        <Deferred v-if="hasActiveAccess && !search" data="browse">
            <template #fallback><MxSkeleton :posters="4" /></template>
            <MxSection v-if="browse?.resume?.length" :title="t('Continue watching')">
                <TitleRail :label="t('Continue watching')" :items="browse.resume" />
            </MxSection>
            <MxSection v-if="browse?.recent?.length" :title="t('Recently watched')">
                <TitleRail :label="t('Recently watched')" :items="browse.recent" />
            </MxSection>
            <MxSection v-if="browse?.fresh?.length" :title="t('New on your servers')">
                <TitleRail :label="t('New on your servers')" :items="recommendationItems(browse.fresh, recommendationLibrary)" />
            </MxSection>
        </Deferred>
        <DiscoverRails v-if="discover !== null && !search" :discover="discover" :catalogue-context="catalogueContext" :search-link="searchLink" @open="openTitle($event)" />

        <Deferred v-if="hasActiveAccess && recommendations !== null && !search" data="recommendations">
            <template #fallback><MxSkeleton :posters="4" :label="t('Loading popular titles…')" /></template>
            <MxSection v-for="row in recommendations" :key="row.title" :title="row.title">
                <TitleRail :label="row.title" :items="recommendationItems(row.items, recommendationLibrary)" />
            </MxSection>
        </Deferred>

        <MyRequests :catalogue-context="catalogueContext" :search-link="searchLink" :history="history" :loading="historyLoading" :error="historyError" :destinations="historyDestinations"
            :server="historyServer" :limit="historyLimit"
            @retry="reloadSection('history')" @server="filterHistory($event)" @more="filterHistory(historyServer, historyLimit + 20)"
            @read="router.post($event.readUrl, {}, { preserveScroll: true, onSuccess: loadSections })" @details="openEntry" />

        <TitleDetail :title="selected" :mode="mode" :direct="direct" :target="target" :destination-name="destinationName" :search="search"
            :title-url="titleUrl" :quote-url="quoteUrl" :submit-url="submitUrl" :submission-url="submissionUrl"
            :remaining="remaining" :can-submit="canSubmit" :can-verify-playback="canVerifyPlayback" :mail-enabled="mailEnabled" :watch-links="selectedLinks"
            @close="selected = null" @checked="checked" @submitted="loadSections" @saved="showSavedRequest" />
    </AppShell>
</template>
