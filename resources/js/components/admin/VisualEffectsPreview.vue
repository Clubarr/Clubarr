<script setup>
import { onUnmounted, ref, watch } from 'vue';
import { mountVisualEffects, previewOptions } from '../../../theme/visual-effects.js';
import { t } from '../../support/i18n.js';

const props = defineProps({ settings: { type: Object, required: true } });
const host = ref(null);
const playing = ref(false);
let stop = () => {};
function pause() {
    stop();
    stop = () => {};
    playing.value = false;
}
function play() {
    pause();
    if (!host.value) return;
    playing.value = true;
    stop = mountVisualEffects(host.value, [previewOptions(props.settings)]);
}
watch(() => props.settings, () => { if (playing.value) play(); }, { deep: true });
onUnmounted(pause);
</script>

<template>
    <div class="visual-preview">
        <div ref="host" class="visual-preview-stage">
            <div class="visual-preview-card">
                <p>{{ t('Seasonal effects preview') }}</p>
                <h3>{{ t('Welcome to Clubarr') }}</h3>
                <p>{{ t('Your theme stays unchanged.') }}</p>
            </div>
        </div>
        <div class="cx-actions">
            <button type="button" class="cx-btn is-primary" @click="play">{{ playing ? t('Replay') : t('Play preview') }}</button>
            <button type="button" class="cx-btn" :disabled="!playing" @click="pause">{{ t('Stop preview') }}</button>
        </div>
        <p class="cx-hint">{{ t('Preview unsaved settings. Your reduced-motion preference is respected.') }}</p>
    </div>
</template>

<style scoped src="../../../theme/components/admin/VisualEffectsPreview.css"></style>
