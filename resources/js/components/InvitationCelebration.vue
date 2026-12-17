<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { mountVisualEffects, effectsAllowed, setBrowserEffects } from '../../theme/visual-effects.js';
import { ArrowRight, Check, Clapperboard, Sparkles } from '../../theme/icons.js';
import { t } from '../support/i18n.js';

const props = defineProps({ celebration: { type: Object, required: true } });
const page = usePage();
const brand = computed(() => page.props.branding ?? { name: 'Clubarr', logo: null });
const dialog = ref(null);
const heading = ref(null);
const motion = computed(() => props.celebration.motion && page.props.themeMotionEnabled !== false);
let stop = () => {};
let lastKey = null;

function close() {
    stop();
    stop = () => {};
    if (dialog.value?.open) dialog.value.close();
}
async function proceed() {
    const el = dialog.value;
    stop();
    el.classList.add('is-leaving');
    const exit = el.getAnimations().find(animation => animation.animationName?.startsWith('invitation-exit'));
    if (exit) await Promise.allSettled([exit.finished]);
    el.classList.remove('is-leaving');
    if (el.open) close();
}
function open() {
    close();
    const data = props.celebration;
    if (!effectsAllowed(page.props.themePreferences?.visualEffects) || !data?.key || lastKey === data.key || !dialog.value?.showModal) return;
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
        heading.value.focus({ preventScroll: true });
        dialog.value.scrollTop = 0;
        if (motion.value) stop = mountVisualEffects(dialog.value, [{ preset: 'invitation', intensity: data.intensity, density: 26, speed: 80 }], { celebration: true });
    } catch {
        close();
    }
}
function disableEffects() {
    const url = page.props.themePreferences?.saveUrl;
    if (url) {
        router.post(url, { visual_effects: false }, { preserveScroll: true, preserveState: true, onSuccess: close });
    } else {
        setBrowserEffects(false);
        close();
    }
}
onMounted(open);
watch(() => props.celebration.key, open);
watch(motion, enabled => { if (!enabled) stop(); });
watch(() => page.props.themePreferences?.visualEffects, enabled => { if (enabled === false) close(); });
onUnmounted(close);
</script>

<template>
    <dialog ref="dialog" class="clubarr-celebration" :data-celebration-intensity="celebration.intensity" :data-celebration-motion="motion ? 'on' : 'off'" aria-labelledby="celebration-heading" @cancel.prevent="close" @close="dialog?.closest('#mx-content')?.focus({ preventScroll: true })">
        <div class="celebration-lights" aria-hidden="true"></div>
        <section class="celebration-card">
            <div class="celebration-emblem" aria-hidden="true">
                <img v-if="brand.logo" :src="brand.logo" alt="">
                <Clapperboard v-else data-icon-role="navigation" />
            </div>
            <p class="celebration-eyebrow">{{ t('Your exclusive invitation') }}</p>
            <h2 ref="heading" tabindex="-1" autofocus id="celebration-heading">{{ t('You’re invited!') }}</h2>
            <p class="celebration-welcome">{{ t('Welcome to :site', { site: brand.name }) }}</p>
            <p class="celebration-description">{{ celebration.message || t('Your invitation is ready. Your next adventure starts here.') }}</p>
            <p class="celebration-unlocked"><Check data-icon-role="feedback" aria-hidden="true" />{{ t('Invitation unlocked') }}</p>
            <button type="button" class="celebration-continue mx-btn mx-btn-primary" @click="proceed">
                {{ t('Let’s get started') }} <ArrowRight data-icon-role="navigation" aria-hidden="true" />
            </button>
            <div class="celebration-actions">
                <button type="button" class="mx-btn mx-btn-quiet" @click="disableEffects">
                    <Sparkles data-icon-role="action" aria-hidden="true" /> {{ t('Turn off visual effects') }}
                </button>
                <button type="button" class="mx-btn mx-btn-quiet" @click="close">{{ t('Skip') }}</button>
            </div>
        </section>
    </dialog>
</template>

<style scoped src="../../theme/components/InvitationCelebration.css"></style>
