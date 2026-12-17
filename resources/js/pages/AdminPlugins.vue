<script setup>
import ThemeColorSwatch from '../components/admin/ThemeColorSwatch.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Download, LayoutDashboard, Languages, Package, Palette, ShieldAlert, Store, Upload } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import SectionLinks from '../components/admin/SectionLinks.vue';
import PluginBadges from '../components/admin/PluginBadges.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import TrustedCodeNotice from '../components/admin/TrustedCodeNotice.vue';
import ThemeStudioDraft from '../components/admin/ThemeStudioDraft.vue';
import { t } from '../support/i18n.js';
import { filterInstalled, installedCounts } from '../support/pluginMarketplaceV2.js';

const props = defineProps({ uploadLimitMb: Number,
    site: Object, viewer: Object, urls: Object, current: String, installed: Array, bundled: Array, builtIn: Array, safeMode: Boolean, safeModeByEnv: Boolean, path: String,
    permissions: Object, themes: Array, activeTheme: String, themeStudioDraft: String, themeStudioDraftInvalid: Boolean, themeStudioSources: Array, themeStudioSettings: Object, themeSelections: Object, themeEffects: Object, themeIntensity: String, themeButtonStyles: Object, widgets: Array, widgetLayout: Object,
});
const sections = computed(() => [
    { id: 'installed-plugins', label: t('Installed') },
    { id: 'official-plugins', label: t('Shipped with Clubarr') },
    { id: 'plugin-upload', label: t('Upload a plugin') },
    { id: 'plugin-themes', label: t('Theme') },
    { id: 'theme-studio', label: t('Theme Studio draft') },
    { id: 'plugin-widgets', label: t('Dashboard widgets') },
    { id: 'plugin-recovery', label: t('Recovery mode') },
]);
const busy = ref(false);
const act = (url, data = {}) => {
    if (busy.value) return;
    router.post(url, data, { preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
};
const pluginQuery = ref('');
const pluginState = ref('');
const pluginType = ref('');
const counts = computed(() => installedCounts(props.installed));
const visiblePlugins = computed(() => filterInstalled(props.installed, pluginQuery.value, pluginState.value, pluginType.value));
const page = usePage();
const errors = computed(() => page.props.errors ?? {});

// Upload
const upload = useForm({ file: null, signature: '', trust: false });
const fileInput = ref(null);
function send() {
    upload.post(props.urls.upload, { forceFormData: true, preserveScroll: true, onSuccess: () => { upload.reset(); if (fileInput.value) fileInput.value.value = ''; } });
}

// Themes
const themeChoices = computed(() => props.themes.filter(theme => theme.state === 'enabled'));
const scopes = [
    { key: 'admin', label: t('Admin theme') },
    { key: 'member', label: t('Member theme') },
    { key: 'public', label: t('Public website theme') },
];
const effectOptions = [
    { key: 'glow', label: t('Ambient glow') },
    { key: 'glass', label: t('Glass effects') },
    { key: 'motion', label: t('Animations') },
    { key: 'posters', label: t('Poster animations') },
];
const themeForm = useForm({
    selections: { admin: 'inherit', member: 'inherit', public: 'inherit', ...props.themeSelections },
    effects: { glow: true, glass: true, motion: true, posters: true, ...props.themeEffects },
    intensity: props.themeIntensity ?? 'balanced',
    buttonStyles: { member: 'inherit', public: 'inherit', ...props.themeButtonStyles },
});
function saveThemes() {
    themeForm.post(props.urls.theme, { preserveScroll: true, onSuccess: () => window.location.reload() });
}
const colours = tokens => Object.entries(tokens ?? {}).filter(([, v]) => typeof v === 'string' && /^#[0-9a-f]{3,8}$/i.test(v)).slice(0, 8);

// Widgets: the saved order first, then the rest; hidden ones stay in the list so they can come back.
const widgetOrder = ref([]);
const hidden = ref([...(props.widgetLayout?.hidden ?? [])]);
const byKey = computed(() => Object.fromEntries(props.widgets.map(w => [w.key, w])));
widgetOrder.value = [...new Set([...(props.widgetLayout?.order ?? []), ...props.widgets.map(w => w.key)])].filter(key => byKey.value[key]);
function move(index, by) {
    const list = [...widgetOrder.value];
    const to = index + by;
    if (to < 0 || to >= list.length) return;
    [list[index], list[to]] = [list[to], list[index]];
    widgetOrder.value = list;
}
const saveWidgets = () => act(props.urls.widgets, { order: widgetOrder.value, hidden: hidden.value });

// Recovery mode
const confirmSafe = () => { if (props.safeMode || window.confirm(t('Turn on recovery mode? No plugin code will run until you turn it off.'))) act(props.urls.safeMode, { on: !props.safeMode }); };
const integrationStatus = i => (!i.configured ? ['off', t('Not set up')] : i.status === 'ok' ? ['ok', t('Healthy')] : i.status === 'fail' ? ['fail', t('Failing')] : i.status === 'warn' ? ['warn', t('Warning')] : ['info', t('Set up')]);
</script>

<template>
    <AppShell :title="t('Plugins')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Appearance & plugins')" :title="t('Plugins')" :description="t('Add features, looks and languages to Clubarr.')">
                <Link class="cx-btn" :href="urls.marketplace"><Store data-icon-role="inline" aria-hidden="true" /> {{ t('Marketplace') }}</Link>
                <Link class="cx-btn" :href="urls.languages"><Languages data-icon-role="inline" aria-hidden="true" /> {{ t('Languages') }}</Link>
            </PageHeader>
            <SectionLinks :label="t('Plugins')" :sections="sections" />
            <Notice />
            <p v-if="errors.plugin" class="cx-notice is-fail" role="alert"><ShieldAlert data-icon-role="feedback" aria-hidden="true" />{{ errors.plugin }}</p>
            <p v-if="safeMode" class="cx-notice is-warn" role="status"><ShieldAlert data-icon-role="feedback" aria-hidden="true" />{{ t('Recovery mode is on. No plugin code runs.') }}</p>
            <TrustedCodeNotice />

            <div class="cx-stats">
                <div v-for="[key, label] in [['total', t('Installed')], ['enabled', t('Enabled')], ['failed', t('Failed')], ['updates', t('Updates available')], ['incompatible', t('Not compatible')]]" :key="key" class="cx-stat"><span class="cx-stat-label">{{ label }}</span><strong class="cx-stat-value">{{ counts[key] }}</strong></div>
            </div>
            <Panel id="installed-plugins" :title="t('Installed')" :icon="Package" flush>
                <template #actions><form class="cx-filters" role="search" @submit.prevent>
                    <input v-model="pluginQuery" type="search" maxlength="100" :aria-label="t('Search installed plugins')" :placeholder="t('Search installed plugins')">
                    <select v-model="pluginState" :aria-label="t('Status')"><option value="">{{ t('All statuses') }}</option><option value="enabled">{{ t('Enabled') }}</option><option value="disabled">{{ t('Disabled') }}</option><option value="failed">{{ t('Failed') }}</option></select>
                    <select v-model="pluginType" :aria-label="t('Type')"><option value="">{{ t('All types') }}</option><option value="extension">{{ t('Extensions') }}</option><option value="theme">{{ t('Themes') }}</option><option value="language">{{ t('Language packs') }}</option></select>
                </form></template>
                <ul v-if="visiblePlugins.length" class="cx-list plugin-card-grid">
                    <li v-for="p in visiblePlugins" :key="p.id" class="plugin-installed-row">
                        <div class="cx-list-main">
                            <Link class="cx-link" :href="p.url">{{ p.name }}</Link>
                            <span>{{ p.id }} · {{ t('version :version', { version: p.version }) }}</span>
                            <PluginBadges :state="p.state" :verified="p.verified" :type="p.type" />
                            <small v-if="p.update">{{ t('Update available: :version', { version: p.update.version }) }}</small>
                            <small v-if="!p.compatible" class="cx-error">{{ t('Not compatible with this version of Clubarr.') }}</small>
                            <small v-if="p.error" class="cx-error">{{ p.error }}</small>
                        </div>
                        <div class="cx-actions">
                            <button v-if="p.update" type="button" class="cx-btn is-sm" :disabled="busy" @click="act(p.update.url, { id: p.id })"><Download data-icon-role="hint" aria-hidden="true" /> {{ t('Update') }}<span class="sr-only"> {{ p.name }}</span></button>
                            <Link class="cx-btn is-sm" :href="p.url">{{ t('Details') }}<span class="sr-only"> {{ p.name }}</span></Link>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else-if="installed.length" :icon="Package" :title="t('No matching plugins')" />
                <EmptyState v-else :icon="Package" :title="t('No plugins installed')" :text="t('Install one that ships with Clubarr, from the marketplace, or upload a .zip.')" />
            </Panel>

            <Panel id="official-plugins" :title="t('Shipped with Clubarr')" :description="t('Official plugins that are part of this release.')" :icon="Package" flush>
                <ul v-if="bundled.length" class="cx-list plugin-card-grid">
                    <li v-for="m in bundled" :key="m.id" class="plugin-bundled-row">
                        <div class="cx-list-main">
                            <strong>{{ m.name }}</strong>
                            <span>{{ m.id }} · {{ t('version :version', { version: m.version }) }}</span>
                            <span v-if="m.description">{{ m.description }}</span>
                            <span v-if="m.permissions?.length">{{ t('Asks for:') }} {{ m.permissions.map(k => permissions[k] ?? k).join(', ') }}</span>
                            <PluginBadges :verified="true" :type="m.type" />
                        </div>
                        <button type="button" class="cx-btn is-sm" :disabled="busy || !m.compatible" @click="act(m.install, { id: m.id })"><Download data-icon-role="hint" aria-hidden="true" /> {{ t('Install') }}<span class="sr-only"> {{ m.name }}</span></button>
                    </li>
                </ul>
                <EmptyState v-else :icon="Package" :title="t('Everything that ships with Clubarr is installed')" />
            </Panel>

            <Panel :title="t('Built-in integrations')" :description="t('Part of Clubarr itself. Set them up under Integrations.')" :icon="Package" flush>
                <ul class="cx-list">
                    <li v-for="i in builtIn" :key="i.name">
                        <div class="cx-list-main"><strong>{{ i.name }}</strong><small v-if="i.lastError" class="cx-error">{{ i.lastError }}</small></div>
                        <StatusBadge :status="integrationStatus(i)[0]" :label="integrationStatus(i)[1]" />
                    </li>
                </ul>
                <template v-if="urls.integrations" #footer><Link class="cx-link" :href="urls.integrations">{{ t('Open integrations') }}</Link></template>
            </Panel>

            <Panel id="plugin-upload" :title="t('Upload a plugin')" :description="t('A .zip package of at most :mb MB. Its files are checked before anything is installed.', { mb: uploadLimitMb })" :icon="Upload">
                <form class="cx-form-grid" @submit.prevent="send">
                    <label class="cx-field">{{ t('Plugin package (.zip)') }}<input ref="fileInput" type="file" accept=".zip,application/zip" required @input="upload.file = $event.target.files[0]"></label>
                    <label class="cx-field">{{ t('Signature (optional)') }}<input v-model.trim="upload.signature" maxlength="200" autocomplete="off"><small>{{ t('A signature from a publisher key you trust makes the plugin verified.') }}</small></label>
                    <label class="cx-check"><input v-model="upload.trust" type="checkbox"> {{ t('I trust this author. Install it even if it is unverified.') }}</label>
                    <small v-if="upload.errors.file || upload.errors.plugin || upload.errors.trust" class="cx-error" role="alert">{{ upload.errors.file ?? upload.errors.plugin ?? upload.errors.trust }}</small>
                    <div><button class="cx-btn is-primary" :disabled="upload.processing || !upload.file">{{ t('Install package') }}</button></div>
                </form>
                <p class="cx-hint">{{ t('Plugins are kept in :path. An installed plugin stays off until you turn it on.', { path }) }}</p>
            </Panel>

            <Panel id="plugin-themes" :title="t('Theme')" :description="t('Choose separate themes and safe visual effects. Existing themes still work.')" :icon="Palette">
                <p v-if="!themeChoices.length" class="cx-hint">{{ t('No theme plugin is turned on. Install and turn one on to choose it here.') }}</p>
                <form class="cx-form-grid" @submit.prevent="saveThemes">
                    <label v-for="scope in scopes" :key="scope.key" class="cx-field">
                        <span>{{ scope.label }}</span>
                        <select v-model="themeForm.selections[scope.key]">
                            <option value="inherit">{{ scope.key === 'public' ? t('Follow member theme') : t('Use inherited theme') }}</option>
                            <option value="default">{{ t('Clubarr\'s own look') }}</option>
                            <option v-if="!['inherit', 'default'].includes(themeForm.selections[scope.key]) && !themeChoices.some(theme => theme.id === themeForm.selections[scope.key])" :value="themeForm.selections[scope.key]" disabled>{{ t('Theme unavailable') }}</option>
                            <option v-for="theme in themeChoices" :key="theme.id" :value="theme.id">{{ theme.name }}</option>
                        </select>
                    </label>
                    <label v-for="scope in scopes.filter(item => item.key !== 'admin')" :key="scope.key" class="cx-field">
                        <span>{{ scope.label }} · {{ t('Button style') }}</span>
                        <select v-model="themeForm.buttonStyles[scope.key]">
                            <option value="inherit">{{ t('Follow theme') }}</option>
                            <option value="filled">{{ t('Filled') }}</option>
                            <option value="outlined">{{ t('Outlined') }}</option>
                            <option value="mixed">{{ t('Mixed') }}</option>
                        </select>
                        <small v-if="themeForm.errors['buttonStyles.' + scope.key]" class="cx-error" role="alert">{{ themeForm.errors['buttonStyles.' + scope.key] }}</small>
                    </label>
                    <fieldset class="cx-field plugin-fields">
                        <legend>{{ t('Member and public effects') }}</legend>
                        <p class="cx-hint">{{ t('Effects are used only when the chosen theme supports them.') }}</p>
                        <label v-for="effect in effectOptions" :key="effect.key" class="cx-check">
                            <input v-model="themeForm.effects[effect.key]" type="checkbox"> {{ effect.label }}
                        </label>
                    </fieldset>
                    <label class="cx-field">
                        <span>{{ t('Motion intensity') }}</span>
                        <select v-model="themeForm.intensity" :disabled="!themeForm.effects.motion">
                            <option value="subtle">{{ t('Subtle') }}</option>
                            <option value="balanced">{{ t('Balanced') }}</option>
                            <option value="immersive">{{ t('Immersive') }}</option>
                        </select>
                        <small class="cx-hint">{{ t('Controls atmosphere effects in supported themes. Reduced motion is respected.') }}</small>
                        <small v-if="themeForm.errors.intensity" class="cx-error" role="alert">{{ themeForm.errors.intensity }}</small>
                    </label>
                    <small v-if="themeForm.errors.theme || errors.theme" class="cx-error" role="alert">{{ themeForm.errors.theme || errors.theme }}</small>
                    <div class="cx-actions"><button type="submit" class="cx-btn is-primary" :disabled="themeForm.processing">{{ t('Save themes') }}</button></div>
                </form>
                <div v-for="theme in themeChoices" :key="theme.id">
                    <strong>{{ theme.name }}</strong>
                    <ul class="cx-chips" :aria-label="t('Colours of :name', { name: theme.name })">
                        <li v-for="[token, value] in colours(theme.tokens?.light)" :key="token" class="cx-chip">
                            <ThemeColorSwatch :value="value" /> {{ token }}
                        </li>
                    </ul>
                </div>
            </Panel>

            <Panel id="theme-studio" :title="t('Theme Studio draft')" :description="t('Customize, save and preview a V3 draft without activating it.')">
                <ThemeStudioDraft :saved-draft="themeStudioDraft" :saved-draft-invalid="themeStudioDraftInvalid" :save-url="urls.themeDraft" :export-url="urls.themeDraftExport" :sources="themeStudioSources" :settings="themeStudioSettings" :export-errors="errors" />
            </Panel>

            <Panel id="plugin-widgets" :title="t('Dashboard widgets')" :description="t('Cards that plugins add to the overview. Reorder or hide them.')" :icon="LayoutDashboard" flush>
                <ul v-if="widgetOrder.length" class="cx-list">
                    <li v-for="(key, index) in widgetOrder" :key="key">
                        <div class="cx-list-main"><strong>{{ byKey[key].label }}</strong><small>{{ byKey[key].plugin }}</small></div>
                        <label class="cx-check"><input v-model="hidden" type="checkbox" :value="key"> {{ t('Hide') }}<span class="sr-only"> {{ byKey[key].label }}</span></label>
                        <div class="cx-actions">
                            <button type="button" class="cx-icon-btn" :disabled="index === 0" :aria-label="t('Move :name up', { name: byKey[key].label })" @click="move(index, -1)"><ArrowUp data-icon-role="action" /></button>
                            <button type="button" class="cx-icon-btn" :disabled="index === widgetOrder.length - 1" :aria-label="t('Move :name down', { name: byKey[key].label })" @click="move(index, 1)"><ArrowDown data-icon-role="action" /></button>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else :icon="LayoutDashboard" :title="t('No plugin widgets')" :text="t('Widgets appear here when an enabled plugin adds one.')" />
                <template v-if="widgetOrder.length" #footer><button type="button" class="cx-btn is-primary" :disabled="busy" @click="saveWidgets">{{ t('Save widgets') }}</button></template>
            </Panel>

            <Panel id="plugin-recovery" :title="t('Recovery mode')" :icon="ShieldAlert">
                <p>{{ t('Recovery mode stops all plugin code from running, so you can get back in if a plugin breaks Clubarr. Your plugins and their data are kept.') }}</p>
                <p v-if="safeModeByEnv" class="cx-hint">{{ t('It is also forced on by the server settings, so it cannot be turned off here.') }}</p>
                <div class="cx-actions plugin-action-space">
                    <StatusBadge :status="safeMode ? 'warn' : 'ok'" :label="safeMode ? t('Recovery mode is on') : t('Recovery mode is off')" />
                    <button type="button" class="cx-btn" :disabled="busy || (safeModeByEnv && safeMode)" @click="confirmSafe">{{ safeMode ? t('Turn off recovery mode') : t('Turn on recovery mode') }}</button>
                </div>
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminPlugins.css"></style>
