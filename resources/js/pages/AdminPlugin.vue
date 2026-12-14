<script setup>
import { announceEffectsChange } from '../../theme/visual-effects.js';
import { fieldRows } from '../../theme/geometry.js';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Power, PowerOff, ScrollText, Settings2, ShieldAlert, Trash2 } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import PluginBadges from '../components/admin/PluginBadges.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import ThemePreview from '../components/admin/ThemePreview.vue';
import VisualEffectsPreview from '../components/admin/VisualEffectsPreview.vue';
import SeasonsStudio from '../components/admin/SeasonsStudio.vue';
import { isSeasonsStudio, seasonSettings } from '../support/seasonsStudio.js';
import TrustedCodeNotice from '../components/admin/TrustedCodeNotice.vue';
import { dateTime } from '../support/format.js';
import { t } from '../support/i18n.js';
import { settingsPayload } from '../support/pluginMarketplaceV2.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, plugin: Object, fields: Array, errorLog: Array, themePreview: Object, themePreviewSettings: Object });
const page = usePage();
const failure = computed(() => page.props.errors?.plugin);
const hasCode = computed(() => props.plugin.type === 'extension');
const busy = ref(false);
const post = url => { if (!busy.value) router.post(url, {}, { preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; }, onSuccess: () => { if (seasonsStudio.value) announceEffectsChange(); } }); };

const seasonsStudio = computed(() => isSeasonsStudio(props.plugin));
const form = useForm({ values: seasonsStudio.value ? seasonSettings(props.fields) : Object.fromEntries(props.fields.map(f => [f.name, f.type === 'secret' ? '' : (f.value ?? (f.type === 'boolean' ? false : ''))])) });
const save = () => {
    // A secret left blank keeps what is stored.
    form.transform(data => ({ values: settingsPayload(props.fields, data.values) }))
        .post(props.urls.configure, { preserveScroll: true, onSuccess: () => { props.fields.filter(f => f.type === 'secret').forEach(f => { form.values[f.name] = ''; }); form.defaults(); if (seasonsStudio.value) announceEffectsChange(); } });
};

const removing = ref(false);
const removeData = ref(false);
const remove = () => { if (!busy.value) router.delete(props.urls.uninstall, { data: { remove_data: removeData.value }, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; }, onSuccess: () => { removing.value = false; removeData.value = false; announceEffectsChange(); } }); };
const links = computed(() => [['homepage', t('Website')], ['repository', t('Source code')]].filter(([k]) => /^https:\/\//.test(props.plugin[k] ?? '')));
</script>

<template>
    <AppShell :title="plugin.name" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Plugin')" :title="plugin.name" :description="plugin.description">
                <Link class="cx-btn" :href="urls.plugins"><ArrowLeft data-icon-role="inline" aria-hidden="true" /> {{ t('All plugins') }}</Link>
                <button v-if="plugin.state !== 'enabled'" type="button" class="cx-btn is-primary" :disabled="busy || !plugin.compatible || plugin.requires.some(r => !r.ok)" @click="post(urls.enable)"><Power data-icon-role="inline" aria-hidden="true" /> {{ t('Turn on') }}</button>
                <button v-else type="button" class="cx-btn" :disabled="busy" @click="post(urls.disable)"><PowerOff data-icon-role="inline" aria-hidden="true" /> {{ t('Turn off') }}</button>
                <button type="button" class="cx-btn is-danger" :disabled="busy" @click="removing = true; removeData = false"><Trash2 data-icon-role="inline" aria-hidden="true" /> {{ t('Uninstall') }}</button>
            </PageHeader>
            <Notice />
            <p v-if="failure" class="cx-notice is-fail" role="alert"><ShieldAlert data-icon-role="feedback" aria-hidden="true" />{{ failure }}</p>
            <p v-if="plugin.error" class="cx-notice is-fail" role="alert"><ShieldAlert data-icon-role="feedback" aria-hidden="true" />{{ plugin.error }}</p>
            <TrustedCodeNotice v-if="hasCode" />
            <p v-if="hasCode && plugin.state !== 'enabled'" class="cx-hint">{{ t('Turning it on lets its code run inside Clubarr with full access to your system.') }}</p>

            <Panel v-if="themePreview" :title="t('Theme preview')">
                <ThemePreview :theme="themePreview" :name="plugin.name" :id="plugin.id" :version="plugin.version" :enabled="plugin.state === 'enabled'" :compatible="!!plugin.compatible" :settings="themePreviewSettings" :apply-url="urls.theme" />
            </Panel>
            <SeasonsStudio v-if="seasonsStudio" :values="form.values" :fields="fields" :errors="form.errors" :processing="form.processing" :dirty="form.isDirty" :enabled="plugin.state === 'enabled'" @change="(key, value) => form.values[key] = value" @save="save" @reset="form.reset(); form.clearErrors()" />
            <Panel v-else-if="plugin.permissionList.some(p => p.key === 'visual.effects') && fields.some(f => f.name === 'preset')" :title="t('Visual effects preview')">
                <VisualEffectsPreview :settings="form.values" />
            </Panel>
            <div class="cx-grid cx-grid-2">
                <Panel :title="t('Details')" :icon="ScrollText">
                    <dl class="cx-dl">
                        <dt>{{ t('Status') }}</dt><dd><PluginBadges :state="plugin.state" :verified="plugin.verified" :type="plugin.type" /></dd>
                        <dt>{{ t('Identifier') }}</dt><dd class="cx-mono">{{ plugin.id }}</dd>
                        <dt>{{ t('Version') }}</dt><dd>{{ plugin.version }}</dd>
                        <dt>{{ t('Author') }}</dt><dd>{{ plugin.author ?? '—' }}</dd>
                        <dt>{{ t('License') }}</dt><dd>{{ plugin.license ?? '—' }}</dd>
                        <dt>{{ t('Source') }}</dt><dd>{{ plugin.source }}</dd>
                        <dt>{{ t('Works with Clubarr') }}</dt><dd>{{ plugin.clubarr ?? '—' }} <StatusBadge :status="plugin.compatible ? 'ok' : 'fail'" :label="plugin.compatible ? t('Compatible') : t('Not compatible')" /></dd>
                        <dt>{{ t('Checksum') }}</dt><dd class="cx-mono plugin-checksum">{{ plugin.checksum ?? '—' }}</dd>
                        <dt>{{ t('Installed') }}</dt><dd>{{ dateTime(plugin.installedAt) }}</dd>
                        <dt>{{ t('Updated') }}</dt><dd>{{ dateTime(plugin.updatedAt) }}</dd>
                    </dl>
                    <p v-if="links.length" class="cx-actions">
                        <a v-for="[key, label] in links" :key="key" class="cx-link" :href="plugin[key]" target="_blank" rel="noopener noreferrer">{{ label }}</a>
                    </p>
                </Panel>
                <Panel :title="t('Permissions and dependencies')" :icon="ShieldAlert">
                    <h3>{{ t('Permissions it asked for') }}</h3>
                    <ul v-if="plugin.permissionList.length"><li v-for="p in plugin.permissionList" :key="p.key">{{ p.label }}</li></ul>
                    <p v-else class="cx-hint">{{ t('None. Themes and language packs need no permissions.') }}</p>
                    <h3>{{ t('Needs other plugins') }}</h3>
                    <ul v-if="plugin.requires.length" class="cx-list">
                        <li v-for="r in plugin.requires" :key="r.id"><div class="cx-list-main"><span class="cx-mono">{{ r.id }} {{ r.constraint }}</span></div><StatusBadge :status="r.ok ? 'ok' : 'fail'" :label="r.ok ? t('Ready') : t('Missing or off')" /></li>
                    </ul>
                    <p v-else class="cx-hint">{{ t('Nothing.') }}</p>
                    <template v-if="plugin.dependents.length">
                        <h3>{{ t('Used by') }}</h3>
                        <ul><li v-for="d in plugin.dependents" :key="d" class="cx-mono">{{ d }}</li></ul>
                    </template>
                </Panel>
            </div>

            <Panel v-if="fields.length && !seasonsStudio" :title="t('Settings')" :icon="Settings2">
                <p v-if="fields.some(f => f.type === 'secret')" class="cx-hint">{{ t('Blank secret fields keep their saved values.') }}</p>
                <form class="cx-form-grid plugin-settings-grid" @submit.prevent="save">
                    <template v-for="f in fields" :key="f.name">
                        <label v-if="f.type === 'boolean'" class="cx-check"><input v-model="form.values[f.name]" type="checkbox"> {{ f.label ?? f.name }}</label>
                        <label v-else class="cx-field">{{ f.label ?? f.name }}
                            <textarea v-if="f.type === 'textarea'" v-model="form.values[f.name]" :rows="fieldRows" />
                            <select v-else-if="f.type === 'select'" v-model="form.values[f.name]"><option v-for="(label, value) in f.options ?? {}" :key="value" :value="value">{{ label }}</option></select>
                            <input v-else-if="f.type === 'number'" v-model.number="form.values[f.name]" type="number" :min="f.min" :max="f.max">
                            <input v-else-if="f.type === 'secret'" v-model="form.values[f.name]" type="password" autocomplete="new-password" :placeholder="f.set ? t('Saved. Leave blank to keep it.') : ''">
                            <input v-else v-model="form.values[f.name]" type="text">
                            <small v-if="f.help">{{ f.help }}</small>
                            <small v-if="form.errors['values.' + f.name]" class="cx-error" role="alert">{{ form.errors['values.' + f.name] }}</small>
                        </label>
                    </template>
                    <div class="cx-actions"><button class="cx-btn is-primary" :disabled="form.processing || !form.isDirty">{{ t('Save settings') }}</button><button type="button" class="cx-btn" :disabled="form.processing || !form.isDirty" @click="form.reset(); form.clearErrors()">{{ t('Reset unsaved changes') }}</button></div>
                </form>
            </Panel>

            <Panel :title="t('Error log')" :description="t('The latest errors this plugin caused.')" :icon="ScrollText" flush>
                <ul v-if="errorLog.length" class="cx-list">
                    <li v-for="(e, i) in errorLog" :key="i"><div class="cx-list-main"><strong>{{ e.message }}</strong><small v-if="e.context">{{ e.context }}</small></div><span class="cx-list-aside">{{ dateTime(e.created_at) }}</span></li>
                </ul>
                <EmptyState v-else :icon="ScrollText" :title="t('No errors')" />
            </Panel>
        </div>
        <ConfirmDialog :open="removing" :title="t('Uninstall :name?', { name: plugin.name })" :confirm-label="t('Uninstall')" :cancel-label="t('Cancel')" danger :busy="busy" @close="!busy && (removing = false)" @confirm="remove">
            <p>{{ t('The plugin stops working and its files are removed.') }}</p>
            <label class="cx-check"><input v-model="removeData" type="checkbox"> {{ t('Also remove its settings and data') }}</label>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminPlugin.css"></style>
