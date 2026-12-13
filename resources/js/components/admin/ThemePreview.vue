<script setup>
import { Film, Moon, Sun, Play, RotateCcw, Palette, CheckCircle2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';
import { previewStyle, previewOptions, applyPayload } from '../../support/themePreview.js';

const props = defineProps({
    theme: { type: Object, required: true },
    name: String, id: String, version: String, enabled: Boolean, compatible: Boolean,
    settings: { type: Object, default: () => ({}) }, applyUrl: String, compact: Boolean,
});
const mode = ref('dark');
const scope = ref('member');
const options = ref(previewOptions(props.settings));
const saveEffects = ref(false);
const replay = ref(0);
const applying = ref(false);
const error = ref('');
const expanded = ref(!props.compact);
const styles = computed(() => previewStyle(props.theme, mode.value, options.value, scope.value, props.settings.brandAccent, props.settings.animations !== false, props.settings.buttonStyles));
const supported = computed(() => [2, 3].includes(props.theme.engine) && scope.value !== 'admin');
const active = computed(() => props.enabled && props.settings.active?.[scope.value] === props.id);
const canApply = computed(() => props.enabled && props.compatible && !props.settings.safeMode && !!props.applyUrl);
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
            <strong><Palette :size="15" aria-hidden="true" /> {{ t('Theme preview') }}</strong>
            <div class="cx-actions">
                <button type="button" class="cx-btn is-sm" :aria-pressed="mode === 'light'" @click="mode = 'light'"><Sun :size="14" aria-hidden="true" /> {{ t('Light') }}</button>
                <button type="button" class="cx-btn is-sm" :aria-pressed="mode === 'dark'" @click="mode = 'dark'"><Moon :size="14" aria-hidden="true" /> {{ t('Dark') }}</button>
            </div>
        </div>
        <div :key="replay + ':' + mode + ':' + scope" class="tp-stage" :style="styles" :data-scope="scope" :aria-label="t('Illustrative theme preview')">
            <div class="tp-nav"><Film :size="17" aria-hidden="true" /><b>{{ name }}</b><span>{{ t('Preview') }}</span></div>
            <div class="tp-body">
                <div class="tp-hero">
                    <div class="tp-copy"><small>{{ t('Preview') }}</small><b>{{ scope === 'admin' ? t('Admin theme') : scope === 'public' ? t('Welcome') : t('Membership') }}</b></div>
                    <div class="tp-ticket"><span>{{ scope === 'admin' ? t('Overview') : t('Member area') }}</span></div>
                    <div class="tp-actions"><div class="tp-cta is-primary"><Play :size="13" aria-hidden="true" /> {{ t('Preview') }}</div><div class="tp-cta">{{ t('My access') }}</div></div>
                </div>
                <div class="tp-content">
                    <div class="tp-card"><CheckCircle2 :size="18" aria-hidden="true" /><b>{{ t('Theme preview') }}</b><small>{{ t('Sample content') }}</small></div>
                    <div class="tp-posters" aria-hidden="true"><div v-for="i in 3" :key="i" class="tp-poster"><Film :size="20" /></div></div>
                </div>
            </div>
        </div>
        <p class="cx-hint">{{ t('Illustrative preview, not a live page. No settings change until you apply.') }}</p>
        <button v-if="compact" type="button" class="cx-btn is-sm" :aria-expanded="expanded" @click="expanded = !expanded">{{ expanded ? t('Hide preview controls') : t('Customize preview') }}</button>
        <div v-if="expanded" class="tp-controls">
            <label class="cx-field">{{ t('Preview and apply to') }}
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
                <div class="cx-actions"><button type="button" class="cx-btn is-sm" @click="replay++">{{ t('Replay animation') }}</button><button type="button" class="cx-btn is-sm" @click="reset"><RotateCcw :size="14" aria-hidden="true" /> {{ t('Reset preview to defaults') }}</button></div>
                <label v-if="canApply" class="cx-check"><input v-model="saveEffects" type="checkbox"> {{ t('Also save these global member and public effect settings') }}</label>
            </template>
            <p v-if="settings.brandAccent" class="cx-hint">{{ t('Your custom brand colour overrides the theme accent.') }}</p>
            <p v-if="active" class="cx-hint" role="status">{{ t('Active for this area') }}</p>
            <p v-if="!canApply && !settings.safeMode" class="cx-hint">{{ t('Install and enable this exact theme version to apply it.') }}</p>
            <p v-if="settings.safeMode" class="cx-hint">{{ t('Recovery mode is on.') }}</p>
            <p v-if="error" class="cx-error" role="alert">{{ error }}</p>
            <button type="button" class="cx-btn is-primary" :disabled="!canApply || applying" @click="apply">{{ applying ? t('Applying theme…') : t('Apply theme') }}</button>
        </div>
    </div>
</template>

<style scoped>
.tp { display: grid; gap: .65rem; min-width: 0; }
.tp-toolbar, .tp-toolbar strong { display: flex; align-items: center; gap: .45rem; flex-wrap: wrap; }
.tp-toolbar { justify-content: space-between; }
.tp-toolbar button[aria-pressed="true"] { border-color: var(--cx-text); font-weight: 700; }
.tp-stage { border: 1px solid var(--tp-line); border-radius: var(--tp-radius); color: var(--tp-text); background: var(--tp-bg); font-family: var(--tp-font); overflow: hidden; min-width: 0; text-align: left; }
.tp-stage * { box-sizing: border-box; }
.tp-nav { display: flex; gap: .5rem; align-items: center; padding: .8rem 1rem; border-bottom: 1px solid var(--tp-line); background: var(--tp-surface); }
.tp-nav svg { color: var(--tp-accent-text); }
.tp-nav span { margin-inline-start: auto; font-size: .75rem; color: var(--tp-muted); }
.tp-body { display: grid; gap: .7rem; padding: .85rem; background-image: radial-gradient(ellipse at 50% 0, color-mix(in srgb, var(--tp-accent) var(--tp-glow), transparent), transparent 70%); background-size: 180% 100%; background-position: 50% 0; }
.tp-hero { display: grid; gap: .6rem; padding: .8rem; border-radius: var(--tp-radius); border: 1px solid var(--tp-line); background: linear-gradient(125deg, color-mix(in srgb, var(--tp-accent) var(--tp-hero), transparent), transparent 80%), var(--tp-surface); }
.tp-copy { display: grid; gap: .25rem; }
.tp-copy small, .tp-card small { color: var(--tp-muted); font-size: .75rem; }
.tp-copy b { font-size: 1.15rem; overflow-wrap: anywhere; }
.tp-ticket { position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem; background: var(--tp-accent); color: var(--tp-on-accent); padding: .7rem; border-radius: var(--tp-radius); font-weight: 650; }
.tp-actions { display: flex; flex-wrap: wrap; gap: .4rem; }
.tp-cta { display: flex; align-items: center; gap: .3rem; min-height: var(--tp-button-height); padding: .3rem var(--tp-button-padding); border: 1px solid var(--tp-secondary-border); background: var(--tp-secondary-bg); color: var(--tp-secondary-text); border-radius: var(--tp-button-radius); font-size: var(--tp-button-font-size); font-weight: var(--tp-button-weight); }
.tp-cta.is-primary { background: var(--tp-primary-bg); color: var(--tp-primary-text); border-color: var(--tp-primary-border); }
.tp-content { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: .6rem; }
.tp-card { padding: var(--v3-padding, var(--tp-card-padding)); display: grid; align-content: center; gap: .35rem; background: color-mix(in srgb, var(--tp-surface) var(--tp-glass), transparent); border: 1px solid var(--tp-line); border-radius: var(--tp-radius); overflow-wrap: anywhere; }
.tp-card svg { width: var(--v3-status-icon, 18px); height: var(--v3-status-icon, 18px); stroke-width: var(--v3-stroke, 2); color: var(--tp-accent-text); }
.tp-posters { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .3rem; align-items: end; }
.tp-poster { display: grid; place-items: center; aspect-ratio: 2/3; border: 1px solid var(--tp-line); border-radius: 5px; background: linear-gradient(140deg, var(--tp-raised), var(--tp-surface)); color: var(--tp-accent-text); }
.tp-poster:nth-child(2) { background: linear-gradient(155deg, color-mix(in srgb,var(--tp-accent) 25%,var(--tp-raised)),var(--tp-surface)); }
.tp-controls { display: grid; gap: .65rem; border-top: 1px solid var(--cx-line); padding-top: .75rem; }
.tp-effects { display: flex; flex-wrap: wrap; gap: .5rem 1rem; border: 0; padding: 0; margin: 0; min-width: 0; }
.tp-effects legend { margin-bottom: .35rem; font-weight: 600; }
@keyframes tp-reveal { from { opacity: .8; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
@keyframes tp-drift { 0% { background-position: 0 0; } 55% { background-position: 100% 0; } 100% { background-position: 50% 0; } }
@keyframes tp-shine { 0%,12% { transform: translateX(-120%); opacity: 0; } 40% { opacity: 1; } 80%,100% { transform: translateX(120%); opacity: 0; } }
@media (prefers-reduced-motion: no-preference) {
    .tp-body { animation: var(--tp-drift) var(--tp-drift-duration) ease-in-out; }
    .tp-hero,.tp-card,.tp-posters { animation: var(--tp-motion) var(--tp-duration) ease-out backwards; }
    .tp-card,.tp-posters { animation-delay: 80ms; }
    .tp-ticket::after { content: ''; position: absolute; inset: 0; pointer-events: none; opacity: 0; background: linear-gradient(115deg,transparent 30%,rgb(255 255 255 / var(--tp-shine-alpha)) 50%,transparent 70%); animation: var(--tp-shine) 3600ms ease-in-out; }
    .tp-poster { transition: transform 200ms ease; }
    .tp-poster:active { transform: translateY(var(--tp-lift)); }
    @media (hover: hover) { .tp-poster:hover { transform: translateY(var(--tp-lift)); } }
}
@media (forced-colors: active) { .tp-stage,.tp-stage *,.tp-ticket::after { animation: none !important; transition: none !important; } .tp-ticket::after { display: none; } }
</style>
