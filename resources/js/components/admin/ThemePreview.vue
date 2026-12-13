<script setup>
import { defaults } from '../../../theme/geometry.js';
import { Film, Moon, Sun, Play, RotateCcw, Palette, CheckCircle2, StatusGlyph } from '../../../theme/icons.js';
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';
import Donut from '../analytics/Donut.vue';
import SeriesChart from '../analytics/SeriesChart.vue';
import Heatmap from '../analytics/Heatmap.vue';
import { isolatedPreviewStyle, previewContrast } from '../../../theme/preview.js';
import { previewOptions, applyPayload } from '../../support/themePreview.js';

const props = defineProps({
    theme: { type: Object, required: true },
    name: String, id: String, version: String, enabled: Boolean, compatible: Boolean,
    settings: { type: Object, default: () => ({}) }, applyUrl: String, compact: Boolean, previewOnly: Boolean, fixedMode: String,
});
const mode = ref(props.fixedMode ?? defaults.previewMode);
watch(() => props.fixedMode, value => { if (value === 'light' || value === 'dark') mode.value = value; });
const scope = ref('member');
const viewport = ref('auto');
const options = ref(previewOptions(props.settings));
const saveEffects = ref(false);
const replay = ref(0);
const applying = ref(false);
const error = ref('');
const expanded = ref(!props.compact);
const styles = computed(() => isolatedPreviewStyle(props.theme, mode.value, options.value, scope.value, props.settings.brandAccent, props.settings.animations !== false, props.settings.buttonStyles));
const contrast = computed(() => previewContrast(styles.value));
const contrastNames = computed(() => ({
    body: t('Page text'), card: t('Card text'), muted: t('Muted text'), accent: t('Accent text'),
    primary: t('Primary button'), secondary: t('Secondary button'),
}));
const chartRevision = computed(() => JSON.stringify(styles.value));
const heatmapData = [[1, 8, 3], [2, 12, 8], [4, 18, 12], [6, 21, 5]];
const chartLabels = ['1', '2', '3', '4', '5'];
const chartSeries = computed(() => [
    { name: t('Requests'), data: [4, 8, 6, 12, 9], type: 'bar' },
    { name: t('Activity'), data: [3, 5, 4, 8, 7], area: true, marks: { 3: 'ok' } },
]);
const chartItems = computed(() => [
    { name: t('Active'), value: 8, tone: 'accent' },
    { name: t('Pending'), value: 3, tone: 'info' },
]);
const supported = computed(() => [2, 3].includes(props.theme.engine) && scope.value !== 'admin');
const active = computed(() => props.enabled && props.settings.active?.[scope.value] === props.id);
const canApply = computed(() => !props.previewOnly && props.enabled && props.compatible && !props.settings.safeMode && !!props.applyUrl);
const controls = [
    { key: 'glow', label: t('Ambient glow') },
    { key: 'glass', label: t('Glass effects') },
    { key: 'motion', label: t('Animations') },
    { key: 'posters', label: t('Poster animations') },
];
watch(() => [props.id, props.version], () => { options.value = previewOptions(props.settings); saveEffects.value = false; error.value = ''; replay.value++; });
watch(scope, () => { saveEffects.value = false; error.value = ''; });
watch(options, () => { replay.value++; }, { deep: true });
function reset() {
    options.value = previewOptions();
    saveEffects.value = false;
    replay.value++;
}
function apply() {
    if (!canApply.value || applying.value) return;
    error.value = '';
    router.post(props.applyUrl, applyPayload(props.id, props.version, scope.value, options.value, saveEffects.value), {
        preserveScroll: true,
        onStart: () => { applying.value = true; },
        onError: errors => { error.value = Object.values(errors).flat().join(' '); },
        onSuccess: () => { window.location.reload(); },
        onFinish: () => { applying.value = false; },
    });
}
</script>

<template>
    <div class="tp">
        <div class="tp-toolbar">
            <strong><Palette data-icon-role="inline" aria-hidden="true" /> {{ t('Theme preview') }}</strong>
            <div v-if="!fixedMode" class="cx-actions">
                <button type="button" class="cx-btn is-sm" :aria-pressed="mode === 'light'" @click="mode = 'light'"><Sun data-icon-role="hint" aria-hidden="true" /> {{ t('Light') }}</button>
                <button type="button" class="cx-btn is-sm" :aria-pressed="mode === 'dark'" @click="mode = 'dark'"><Moon data-icon-role="hint" aria-hidden="true" /> {{ t('Dark') }}</button>
            </div>
        </div>
        <label v-if="previewOnly" class="cx-field">{{ t('Preview width') }}
            <select v-model="viewport" class="tp-width-select">
                <option value="auto">{{ t('Available width') }}</option><option value="phone">{{ t('Phone') }}</option>
                <option value="tablet">{{ t('Tablet') }}</option><option value="desktop">{{ t('Desktop') }}</option>
            </select>
        </label>
        <div :key="replay + ':' + mode + ':' + scope" class="tp-stage" :style="styles" :data-scope="scope" :data-preview-width="viewport" :aria-label="t('Illustrative theme preview')">
            <div class="tp-nav"><Film data-icon-role="feedback" aria-hidden="true" /><b>{{ name }}</b><span>{{ t('Preview') }}</span></div>
            <div v-if="previewOnly" class="tp-sample-nav"><span>{{ t('Overview') }}</span><span>{{ t('My access') }}</span><span>{{ t('Requests') }}</span></div>
            <div class="tp-body">
                <div class="tp-hero">
                    <div class="tp-copy"><small>{{ t('Preview') }}</small><b>{{ scope === 'admin' ? t('Admin theme') : scope === 'public' ? t('Welcome') : t('Membership') }}</b></div>
                    <div class="tp-ticket"><span>{{ scope === 'admin' ? t('Overview') : t('Member area') }}</span></div>
                    <div class="tp-actions"><div class="tp-cta is-primary"><Play data-icon-role="metadata" aria-hidden="true" /> {{ t('Preview') }}</div><div class="tp-cta">{{ t('My access') }}</div></div>
                </div>
                <div class="tp-content">
                    <div class="tp-card"><CheckCircle2 data-icon-role="navigation" aria-hidden="true" /><b>{{ t('Theme preview') }}</b><small>{{ t('Sample content') }}</small></div>
                    <div class="tp-posters" aria-hidden="true"><div v-for="i in 3" :key="i" class="tp-poster"><Film data-icon-role="heading" /></div></div>
                </div>
                <template v-if="previewOnly">
                    <div class="tp-sample-form">
                        <label>{{ t('Name') }}<input type="text" :placeholder="t('Sample content')" disabled /></label>
                        <label>{{ t('Status') }}<select disabled><option>{{ t('Active') }}</option></select></label>
                    </div>
                    <div class="tp-sample-status">
                        <span><StatusGlyph role="check" data-icon-role="feedback" /> {{ t('Active') }}</span>
                        <span><StatusGlyph role="warn" data-icon-role="feedback" /> {{ t('Pending') }}</span>
                        <span><StatusGlyph role="fail" data-icon-role="feedback" /> {{ t('Not working') }}</span>
                    </div>
                    <div class="tp-sample-notice"><StatusGlyph role="warn" /><span>{{ t('Needs attention') }}</span></div>
                    <div class="tp-sample-empty"><Film aria-hidden="true" /><span>{{ t('No entries') }}</span></div>
                    <div class="tp-sample-skeleton" aria-hidden="true"></div>
                    <div class="tp-sample-dialog"><b>{{ t('Dialog preview') }}</b><p>{{ t('Sample content') }}</p><div class="tp-cta">{{ t('Close') }}</div></div>
                    <div class="tp-sample-metrics">
                        <div class="tp-card" v-for="i in 3" :key="i"><b>{{ i * 12 }}</b><small>{{ t('Activity') }}</small></div>
                    </div>
                    <div class="tp-sample-layout">
                        <div class="tp-card" v-for="i in 3" :key="i"><b>{{ t('Overview') }} {{ i }}</b><small>{{ t('Sample content') }}</small></div>
                    </div>
                    <div class="tp-sample-libraries">
                        <div class="tp-card" v-for="i in 2" :key="i"><Film aria-hidden="true" /><b>{{ t('Library') }} {{ i }}</b></div>
                    </div>
                    <div class="tp-sample-requests">
                        <div class="tp-card" v-for="i in 2" :key="i"><b>{{ t('Requests') }} {{ i }}</b><small>{{ t('Pending') }}</small></div>
                    </div>
                    <div :key="chartRevision" class="tp-sample-charts">
                        <div class="tp-card"><b>{{ t('Activity') }}</b><SeriesChart :labels="chartLabels" :series="chartSeries" :label="t('Activity')" prefix="tp" /></div>
                        <div class="tp-card"><b>{{ t('Status') }}</b><Donut :items="chartItems" :label="t('Status')" prefix="tp" /></div>
                        <div class="tp-card tp-heatmap"><b>{{ t('Activity') }}</b><Heatmap :data="heatmapData" :label="t('Activity')" prefix="tp" /></div>
                    </div>
                </template>
            </div>
        </div>
        <div v-if="previewOnly" class="tp-contrast">
            <strong>{{ t('Flat colour contrast') }}</strong>
            <p class="cx-hint">{{ t('Normal text target: 4.5:1. These checks do not cover images, gradients, focus or the live page.') }}</p>
            <dl>
                <div v-for="row in contrast" :key="row.key">
                    <dt>{{ contrastNames[row.key] }}</dt>
                    <dd>{{ row.ratio === null ? t('Unavailable') : row.ratio.toFixed(2) + ':1' }} · {{ row.pass ? t('Pass') : t('Review') }}</dd>
                </div>
            </dl>
        </div>
        <p class="cx-hint">{{ previewOnly ? t('Draft preview. No settings are saved.') : t('Illustrative preview, not a live page. No settings change until you apply.') }}</p>
        <button v-if="compact" type="button" class="cx-btn is-sm" :aria-expanded="expanded" @click="expanded = !expanded">{{ expanded ? t('Hide preview controls') : t('Customize preview') }}</button>
        <div v-if="expanded" class="tp-controls">
            <label class="cx-field">{{ previewOnly ? t('Preview area') : t('Preview and apply to') }}
                <select v-model="scope"><option value="member">{{ t('Member theme') }}</option><option value="public">{{ t('Public website theme') }}</option><option value="admin">{{ t('Admin theme') }}</option></select>
            </label>
            <template v-if="supported">
                <fieldset class="tp-effects">
                    <legend>{{ t('Preview effects') }}</legend>
                    <label v-for="control in controls" :key="control.key" class="cx-check"><input v-model="options[control.key]" type="checkbox" :disabled="!theme.effects?.[control.key] || theme.effects[control.key] === 'off'"> {{ control.label }}</label>
                </fieldset>
                <label v-if="theme.effects?.motion === 'atmospheric'" class="cx-field">{{ t('Motion intensity') }}
                    <select v-model="options.intensity" :disabled="!options.motion"><option value="subtle">{{ t('Subtle') }}</option><option value="balanced">{{ t('Balanced') }}</option><option value="immersive">{{ t('Immersive') }}</option></select>
                </label>
                <p v-if="settings.animations === false" class="cx-hint">{{ t('Global animations are turned off.') }}</p>
                <div class="cx-actions"><button type="button" class="cx-btn is-sm" @click="replay++">{{ t('Replay animation') }}</button><button type="button" class="cx-btn is-sm" @click="reset"><RotateCcw data-icon-role="hint" aria-hidden="true" /> {{ t('Reset preview to defaults') }}</button></div>
                <label v-if="canApply" class="cx-check"><input v-model="saveEffects" type="checkbox"> {{ t('Also save these global member and public effect settings') }}</label>
            </template>
            <p v-if="settings.brandAccent" class="cx-hint">{{ t('Your custom brand colour overrides the theme accent.') }}</p>
            <p v-if="active" class="cx-hint" role="status">{{ t('Active for this area') }}</p>
            <p v-if="!previewOnly && !canApply && !settings.safeMode" class="cx-hint">{{ t('Install and enable this exact theme version to apply it.') }}</p>
            <p v-if="settings.safeMode" class="cx-hint">{{ t('Recovery mode is on.') }}</p>
            <p v-if="error" class="cx-error" role="alert">{{ error }}</p>
            <button v-if="!previewOnly" type="button" class="cx-btn is-primary" :disabled="!canApply || applying" @click="apply">{{ applying ? t('Applying theme…') : t('Apply theme') }}</button>
        </div>
    </div>
</template>

<style scoped src="../../../theme/components/admin/ThemePreview.css"></style>
