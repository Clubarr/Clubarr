<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { counterFrame, motionDuration } from '../../support/motion.js';

const props = defineProps({ value: { type: Number, required: true }, format: { type: Function, required: true } });
const page = usePage();
const target = computed(() => Math.max(0, Math.round(Number.isFinite(props.value) ? props.value : 0)));
const duration = computed(() => page.props.themeMotionEnabled === false ? 0 : motionDuration(page.props.themeAtmosphere?.member));
const shown = ref(target.value);
let frame = null;
let media = null;
let mounted = false;

function cancel() {
    if (frame !== null) cancelAnimationFrame(frame);
    frame = null;
}
function settle() {
    cancel();
    shown.value = target.value;
}
function animate(from) {
    settle();
    const to = target.value, ms = duration.value;
    if (!mounted || !ms || !media || media.matches || document.hidden || from === to) return;
    shown.value = from;
    let start;
    const tick = time => {
        start ??= time;
        const progress = (time - start) / ms;
        shown.value = counterFrame(from, to, progress);
        if (progress < 1) frame = requestAnimationFrame(tick);
        else frame = null;
    };
    frame = requestAnimationFrame(tick);
}
onMounted(() => {
    mounted = true;
    media = typeof matchMedia === 'function' ? matchMedia('(prefers-reduced-motion: reduce), (forced-colors: active)') : null;
    media?.addEventListener?.('change', settle);
    document.addEventListener('visibilitychange', settle);
    animate(0);
});
watch([target, duration], () => animate(shown.value));
onUnmounted(() => {
    cancel();
    media?.removeEventListener?.('change', settle);
    if (mounted) document.removeEventListener('visibilitychange', settle);
});
</script>

<template>
    <span v-if="duration">
        <span aria-hidden="true">{{ format(shown) }}</span>
        <span class="mx-sr">{{ format(target) }}</span>
    </span>
    <span v-else>{{ format(target) }}</span>
</template>
