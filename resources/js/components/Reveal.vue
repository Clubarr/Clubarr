<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { observeReveal } from '../../theme/reveal.js';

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

<style scoped src="../../theme/components/Reveal.css"></style>
