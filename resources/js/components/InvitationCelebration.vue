<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { mountVisualEffects } from '../../theme/visual-effects.js';
import { t } from '../support/i18n.js';

const props = defineProps({ celebration: { type: Object, required: true } });
const page = usePage();
const brand = computed(() => page.props.branding ?? { name: 'Clubarr', logo: null });
const dialog = ref(null);
const continueButton = ref(null);
let stop = () => {};
let lastKey = null;

function close() {
    stop();
    stop = () => {};
    if (dialog.value?.open) dialog.value.close();
}
function open() {
    close();
    const data = props.celebration;
    if (!data?.key || lastKey === data.key || !dialog.value?.showModal) return;
    lastKey = data.key;
    try {
        const key = 'clubarr-invite-celebration:' + data.key;
        if (sessionStorage.getItem(key)) return;
        sessionStorage.setItem(key, '1');
    } catch {
        // Storage is optional; the invitation still works.
    }
    try {
        dialog.value.showModal();
        continueButton.value?.focus();
        if (data.motion) stop = mountVisualEffects(dialog.value, [{ preset: 'invitation', intensity: data.intensity, density: 100, speed: 80 }], { celebration: true });
    } catch {
        close();
    }
}
onMounted(open);
watch(() => props.celebration.key, open);
onUnmounted(close);
</script>

<template>
    <dialog ref="dialog" class="clubarr-celebration" :data-celebration-intensity="celebration.intensity" :data-celebration-motion="celebration.motion ? 'on' : 'off'" aria-labelledby="celebration-heading" @cancel.prevent="close" @close="close">
        <div class="celebration-aurora" aria-hidden="true"></div>
        <div class="celebration-rays" aria-hidden="true"></div>
        <section class="celebration-card">
            <button type="button" class="celebration-skip mx-btn" @click="close">{{ t('Skip') }}</button>
            <div class="celebration-emblem" aria-hidden="true">
                <img v-if="brand.logo" :src="brand.logo" alt="">
                <span v-else>✦</span>
            </div>
            <p class="celebration-eyebrow">{{ t('Your exclusive invitation') }}</p>
            <h2 id="celebration-heading">{{ t('You’re invited!') }}</h2>
            <p class="celebration-welcome">{{ t('Welcome to :site', { site: brand.name }) }}</p>
            <p class="celebration-description">{{ celebration.message || t('Your invitation is ready. Your next adventure starts here.') }}</p>
            <p class="celebration-unlocked">{{ t('Invitation unlocked') }}</p>
            <button ref="continueButton" type="button" class="celebration-continue mx-btn mx-btn-primary" @click="close">{{ t('Let’s get started') }}</button>
        </section>
    </dialog>
</template>

<style scoped src="../../theme/components/InvitationCelebration.css"></style>
