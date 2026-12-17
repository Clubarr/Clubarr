<script setup>
import { fieldRows } from '../../theme/geometry.js';
import { Deferred, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck, Download, RefreshCw, Search, ShieldAlert, Store } from '../../theme/icons.js';
import { computed, reactive, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import MarketplaceState from '../components/admin/MarketplaceState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Skeleton from '../components/admin/Skeleton.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import ThemePreview from '../components/admin/ThemePreview.vue';
import TrustedCodeNotice from '../components/admin/TrustedCodeNotice.vue';
import { mark, t } from '../support/i18n.js';
import { approvalKey, filterMarketplace } from '../support/pluginMarketplaceV2.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, entries: Array, sources: Array, registries: Array, categories: [Object, Array], trustedKeys: String, officialKeys: Number, themePreviewSettings: Object });
const REGISTRY_DOCS = 'https://github.com/Clubarr/Clubarr/blob/main/docs/plugins/registry.md';
const TYPES = { extension: mark('Extensions'), theme: mark('Themes'), language: mark('Language packs') };
const page = usePage();
const localFailure = ref('');
const failure = computed(() => localFailure.value || Object.values(page.props.errors ?? {}).flat().filter(Boolean).join(' '));

const query = ref('');
const type = ref(new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search).get('type') ?? '');
const category = ref('');
const availability = ref('');
const shown = computed(() => filterMarketplace(props.entries, { query: query.value, type: type.value, category: category.value, availability: availability.value }));
function clearFilters() {
    query.value = ''; type.value = ''; category.value = ''; availability.value = '';
}
const categoryOptions = computed(() => (Array.isArray(props.categories) ? props.categories.map(c => [c, c]) : Object.entries(props.categories ?? {})));
const safe = url => (/^https:\/\//.test(url ?? '') ? url : null);

// Per card: chosen version and the trust box.
const picks = reactive({});
const trust = reactive({});
const open = reactive({});
const key = e => `${e.source}|${e.id}`;
const chosen = e => (e.versions ?? []).find(v => v.version === (picks[key(e)] ?? e.latest)) ?? e.versions?.[0];
const preview = e => chosen(e)?.version === e.installed && e.installedPreview ? e.installedPreview : chosen(e)?.preview;
const installedVersion = e => !!e.installed && chosen(e)?.version === e.installed;
const installing = ref('');
const pending = ref(null);
const approval = e => approvalKey(e, chosen(e));
function selectVersion(e, version) {
    delete trust[approval(e)];
    picks[key(e)] = version;
    delete trust[approval(e)];
}
function askInstall(e) {
    if (!installing.value && canInstall(e)) pending.value = { entry: e, approval: approval(e) };
}
function confirmInstall() {
    const selection = pending.value;
    if (!selection || approval(selection.entry) !== selection.approval || !canInstall(selection.entry)) { pending.value = null; return; }
    install(selection.entry);
}
function install(e) {
    if (installing.value || !canInstall(e)) return;
    localFailure.value = '';
    if (!props.urls.install) {
        localFailure.value = t('Installation is unavailable. Reload the marketplace and try again.');
        return;
    }
    const v = chosen(e);
    router.post(props.urls.install, { source: e.source, id: e.id, version: v.version, trust: !!trust[approval(e)] }, {
        preserveScroll: true, onStart: () => { installing.value = key(e); }, onSuccess: () => { delete trust[approval(e)]; pending.value = null; }, onFinish: () => { installing.value = ''; },
    });
}
const canInstall = e => { const v = chosen(e); return v && v.version !== e.installed && v.compatible && (v.verified || trust[approval(e)]); };
// The type is shown already; these categories would only repeat it.
const shownCategories = e => (e.categories ?? []).filter(c => !['other', 'themes', 'languages'].includes(c));
const installLabel = e => (!e.installed ? t('Install') : chosen(e)?.version === e.installed ? t('This version is installed') : t('Install this version'));

const sourcesForm = useForm({ registries: (props.registries ?? []).join('\n'), keys: props.trustedKeys ?? '' });
const saveSources = () => sourcesForm.post(props.urls.sources, { preserveScroll: true });
</script>

<template>
    <AppShell :title="t('Marketplace')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Plugins')" :title="t('Marketplace')" :description="t('Plugins, themes and language packs from Clubarr and from the registries you add.')">
                <Link class="cx-btn" :href="urls.plugins"><ArrowLeft data-icon-role="inline" aria-hidden="true" /> {{ t('Installed plugins') }}</Link>
                <button type="button" class="cx-btn" @click="router.post(urls.refresh, {}, { preserveScroll: true })"><RefreshCw data-icon-role="inline" aria-hidden="true" /> {{ t('Check again') }}</button>
            </PageHeader>
            <Notice />
            <p v-if="failure" class="cx-notice is-fail" role="alert"><ShieldAlert data-icon-role="feedback" aria-hidden="true" />{{ failure }}</p>
            <TrustedCodeNotice />

            <Panel :title="t('Browse')" :icon="Store">
                <form class="cx-filters" role="search" @submit.prevent>
                    <label class="cx-field">{{ t('Search') }}<input v-model="query" type="search" :placeholder="t('Name, author or description')"></label>
                    <label class="cx-field">{{ t('Type') }}
                        <select v-model="type"><option value="">{{ t('All types') }}</option><option v-for="(label, k) in TYPES" :key="k" :value="k">{{ t(label) }}</option></select>
                    </label>
                    <label class="cx-field">{{ t('Category') }}
                        <select v-model="category"><option value="">{{ t('All categories') }}</option><option v-for="[k, label] in categoryOptions" :key="k" :value="k">{{ label }}</option></select>
                    </label>
                    <label class="cx-field">{{ t('Availability') }}<select v-model="availability"><option value="">{{ t('All plugins') }}</option><option value="compatible">{{ t('Compatible versions available') }}</option><option value="updates">{{ t('Updates available') }}</option><option value="installed">{{ t('Installed') }}</option><option value="available">{{ t('Not installed') }}</option></select></label>
                    <button type="button" class="cx-btn" @click="clearFilters">{{ t('Clear filters') }}</button>
                </form>
                <Deferred data="entries">
                    <template #fallback><Skeleton :lines="5" :label="t('Loading the marketplace')" /></template>
                    <p class="cx-hint" role="status">{{ t('Showing :shown of :total plugins', { shown: shown.length, total: (entries ?? []).length }) }}</p>
                    <div v-if="shown.length" class="cx-grid cx-grid-2 marketplace-grid-space">
                        <article v-for="e in shown" :key="key(e)" class="cx-panel" :aria-label="e.name">
                            <div class="cx-panel-body marketplace-entry-body">
                                <h3 class="marketplace-entry-text">{{ e.name }}</h3>
                                <span class="cx-chips">
                                    <StatusBadge :status="chosen(e)?.verified ? 'ok' : 'warn'" :label="chosen(e)?.verified ? t('Verified') : t('Unverified')" />
                                    <span v-if="e.official" class="cx-chip"><BadgeCheck data-icon-role="tiny" aria-hidden="true" /> {{ t('Official') }}</span>
                                    <span class="cx-chip">{{ t(TYPES[e.type] ?? e.type) }}</span>
                                    <span v-for="c in shownCategories(e)" :key="c" class="cx-chip">{{ c }}</span>
                                </span>
                                <ThemePreview v-if="e.type === 'theme' && preview(e)" :key="key(e) + ':' + chosen(e)?.version" :theme="preview(e)" :name="e.name" :id="e.id" :version="chosen(e)?.version" :enabled="installedVersion(e) && e.installedState === 'enabled'" :compatible="!!chosen(e)?.compatible" :settings="themePreviewSettings" :apply-url="urls.theme" compact />
                                <p v-else-if="e.type === 'theme'" class="cx-hint">{{ t('Preview available after installing this theme.') }}</p>
                                <p class="marketplace-entry-text">{{ e.description }}</p>
                                <small>{{ e.author }}<template v-if="e.sourceName"> · {{ e.sourceName }}</template></small>
                                <span class="cx-chips">
                                    <StatusBadge v-if="e.update" status="info" :label="t('Update available')" />
                                    <StatusBadge v-else-if="e.installed && !e.installedState" status="info" :label="t('Installed')" />
                                    <MarketplaceState :state="e.installedState" />
                                    <StatusBadge :status="chosen(e)?.compatible ? 'ok' : 'fail'" :label="chosen(e)?.compatible ? t('Works with this Clubarr') : t('Not compatible with this Clubarr')" />
                                </span>
                                <label class="cx-field">{{ t('Version') }}
                                    <select :value="chosen(e)?.version" :aria-label="t('Version of :name', { name: e.name })" @change="selectVersion(e, $event.target.value)">
                                        <option v-for="v in e.versions" :key="v.version" :value="v.version">{{ v.version }}{{ v.version === e.latest ? ' ' + t('(latest)') : '' }}</option>
                                    </select>
                                </label>
                                <template v-if="!installedVersion(e) && chosen(e) && !chosen(e).verified">
                                    <p class="cx-hint">{{ t('This version has no valid signature from a trusted publisher.') }}</p>
                                    <label class="cx-check"><input v-model="trust[approval(e)]" type="checkbox"> {{ t('I trust this author. Install it even if it is unverified.') }}</label>
                                </template>
                                <div class="cx-actions">
                                    <button v-if="!installedVersion(e) || !e.installedUrl" type="button" class="cx-btn is-primary is-sm" :disabled="!canInstall(e) || !!installing" @click="askInstall(e)">
                                        <Download data-icon-role="hint" aria-hidden="true" /> {{ installing === key(e) ? t('Installing…') : installLabel(e) }}<span class="sr-only"> {{ e.name }}</span>
                                    </button>
                                    <Link v-if="e.installedUrl" class="cx-btn is-sm" :class="{ 'is-primary': installedVersion(e) }" :href="e.installedUrl">{{ t('Manage plugin') }}<span class="sr-only"> {{ e.name }}</span></Link>
                                    <a v-if="safe(e.homepage)" class="cx-link" :href="safe(e.homepage)" target="_blank" rel="noopener noreferrer">{{ t('Documentation') }}<span class="sr-only"> {{ e.name }}</span></a>
                                    <a v-if="safe(e.repository)" class="cx-link" :href="safe(e.repository)" target="_blank" rel="noopener noreferrer">{{ t('Source code') }}<span class="sr-only"> {{ e.name }}</span></a>
                                </div>
                                <button type="button" class="cx-link marketplace-details-toggle" :aria-expanded="!!open[key(e)]" @click="open[key(e)] = !open[key(e)]">
                                    {{ open[key(e)] ? t('Hide version history') : t('Show version history') }}<span class="sr-only"> {{ e.name }}</span>
                                </button>
                                <ul v-if="open[key(e)]" class="cx-list">
                                    <li v-for="v in e.versions" :key="v.version">
                                        <div class="cx-list-main"><strong>{{ v.version }}</strong><span>{{ v.changelog || t('No changelog.') }}</span><small>{{ t('Needs Clubarr :range', { range: v.clubarr }) }}</small></div>
                                        <StatusBadge :status="v.verified ? 'ok' : 'warn'" :label="v.verified ? t('Verified') : t('Unverified')" />
                                    </li>
                                </ul>
                            </div>
                        </article>
                    </div>
                    <EmptyState v-else-if="(sources ?? []).length || (entries ?? []).length" :icon="Search" :title="t('Nothing matches')" :text="t('Try another search or filter.')" />
                    <EmptyState v-else :icon="Store" :title="t('No registries yet')">
                        <p>{{ t('Nothing outside this server is contacted until you add a registry below.') }}
                            <a class="cx-link" :href="REGISTRY_DOCS" target="_blank" rel="noopener noreferrer">{{ t('How registries work') }}</a></p>
                    </EmptyState>
                </Deferred>
            </Panel>

            <Panel :title="t('Sources')" :description="t('Registries are lists of plugins. Only https addresses are accepted.')" :icon="Store">
                <ul v-if="(sources ?? []).length" class="cx-list marketplace-source-list">
                    <li v-for="s in sources" :key="s.url">
                        <div class="cx-list-main"><strong>{{ s.name || s.url }}</strong><span class="cx-mono marketplace-source-url">{{ s.url }}</span><small v-if="s.error" class="cx-error">{{ s.error }}</small></div>
                        <StatusBadge :status="s.error ? 'fail' : 'ok'" :label="s.error ? t('Could not be read') : t(':count entries', { count: s.count })" />
                    </li>
                </ul>
                <form class="cx-form-grid" @submit.prevent="saveSources">
                    <label class="cx-field">{{ t('Registries, one https address per line') }}
                        <textarea v-model="sourcesForm.registries" :rows="fieldRows" spellcheck="false" autocomplete="off" />
                        <small v-if="sourcesForm.errors.registries" class="cx-error" role="alert">{{ sourcesForm.errors.registries }}</small>
                    </label>
                    <label class="cx-field">{{ t('Trusted publisher keys, one per line') }}
                        <textarea v-model="sourcesForm.keys" :rows="fieldRows" spellcheck="false" autocomplete="off" />
                        <small>{{ t('Plugins signed with one of these keys count as verified. Clubarr already trusts :count official key(s).', { count: officialKeys }) }}</small>
                        <small v-if="sourcesForm.errors.keys" class="cx-error" role="alert">{{ sourcesForm.errors.keys }}</small>
                    </label>
                    <div class="cx-actions">
                        <button class="cx-btn is-primary" :disabled="sourcesForm.processing">{{ t('Save sources') }}</button>
                        <a class="cx-link" :href="REGISTRY_DOCS" target="_blank" rel="noopener noreferrer">{{ t('How registries work') }}</a>
                    </div>
                </form>
            </Panel>
        </div>
        <ConfirmDialog :open="!!pending" :title="t('Review plugin installation')" :confirm-label="t('Install')" :cancel-label="t('Cancel')" :busy="!!installing" @close="!installing && (pending = null)" @confirm="confirmInstall">
            <p v-if="pending"><strong>{{ pending.entry.name }} · {{ chosen(pending.entry)?.version }}</strong></p>
            <p v-if="pending">{{ pending.entry.sourceName ?? pending.entry.source }} · {{ chosen(pending.entry)?.verified ? t('Verified') : t('Unverified') }}</p>
            <p>{{ t('Package contents and dependencies are checked by Clubarr during installation. Verification does not sandbox plugin code.') }}</p>
            <p v-if="failure" class="cx-error" role="alert">{{ failure }}</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminMarketplace.css"></style>
