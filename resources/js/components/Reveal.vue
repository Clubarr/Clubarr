<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { observeReveal } from '../support/reveal.js';

// Fades a section up as it scrolls into view. `delay` staggers siblings.
// Nothing moves for members who ask for reduced motion.
const props = defineProps({ delay: { type: Number, default: 0 } });

const root = ref(null);
let stop;
onMounted(() => { stop = observeReveal(root.value, props.delay); });
onUnmounted(() => stop?.());
</script>

<template>
    <div ref="root" class="reveal"><slot /></div>
</template>

<style scoped>
.reveal {
    opacity: 0; translate: 0 14px;
    transition: opacity .55s cubic-bezier(.16, 1, .3, 1), translate .55s cubic-bezier(.16, 1, .3, 1);
}
.reveal.is-revealed { opacity: 1; translate: 0 0; }

@media (prefers-reduced-motion: reduce) {
    .reveal { opacity: 1; translate: none; transition: none; }
}
</style>
