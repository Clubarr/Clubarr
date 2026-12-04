<script setup>
import { onMounted, onUnmounted, ref, computed } from 'vue';

// remaining === null means no limit.
const props = defineProps({ remaining: { type: Number, default: null }, limit: { type: Number, default: 0 } });

const RADIUS = 42;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;
const calm = typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;

const shown = ref(props.remaining === null || calm ? props.remaining : 0);
const drawn = ref(calm);
const fraction = computed(() => (props.limit > 0 && props.remaining !== null ? Math.min(1, Math.max(0, props.remaining / props.limit)) : 1));
const offset = computed(() => (drawn.value ? CIRCUMFERENCE * (1 - fraction.value) : CIRCUMFERENCE));

let frame;
onMounted(() => {
    drawn.value = true;
    if (props.remaining === null || calm || props.remaining === 0) {
        shown.value = props.remaining;

        return;
    }
    const target = props.remaining;
    const started = performance.now();
    const tick = now => {
        const progress = Math.min((now - started) / 1000, 1);
        shown.value = Math.round(target * (1 - Math.pow(1 - progress, 3)));
        if (progress < 1) frame = requestAnimationFrame(tick);
    };
    frame = requestAnimationFrame(tick);
});
onUnmounted(() => frame && cancelAnimationFrame(frame));
</script>

<template>
    <div class="quota">
        <div class="ring">
            <svg viewBox="0 0 100 100" aria-hidden="true">
                <circle class="track" cx="50" cy="50" :r="RADIUS" fill="none" stroke-width="7" />
                <circle class="arc" cx="50" cy="50" :r="RADIUS" fill="none" stroke-width="7"
                    :stroke-dasharray="CIRCUMFERENCE" :stroke-dashoffset="offset" />
            </svg>
            <b>{{ remaining === null ? '∞' : shown }}</b>
        </div>
        <div class="quota-text">
            <strong>{{ remaining === null ? 'Unlimited requests' : 'requests left' }}</strong>
            <span v-if="remaining !== null && limit > 0" class="muted">of {{ limit }} this week</span>
        </div>
    </div>
</template>

<style scoped>
.quota { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 1rem; align-items: center; margin-bottom: 1rem; }
.ring { position: relative; width: 5.2rem; height: 5.2rem; flex: none; }
.ring svg { width: 100%; height: 100%; transform: rotate(-90deg); }
.track { stroke: var(--line); }
.arc { stroke: var(--accent); stroke-linecap: round; transition: stroke-dashoffset 1.2s cubic-bezier(.16, 1, .3, 1); }
.ring b {
    position: absolute; inset: 0; display: grid; place-items: center;
    font-size: 1.65rem; font-weight: 770; letter-spacing: -.04em; font-variant-numeric: tabular-nums;
}
.quota-text { display: grid; gap: .12rem; }
.quota-text strong { font-size: .95rem; font-weight: 680; }

@media (prefers-reduced-motion: reduce) {
    .arc { transition: none; }
}
</style>
