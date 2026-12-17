<script setup>
import { poster } from '../../../theme/geometry.js';
import { computed, ref, watch } from 'vue';

// A poster that never shows a broken image: no address, or one that fails, shows the title's initial.
const props = defineProps({ src: String, title: { type: String, required: true }, width: { type: Number, default: poster.defaultWidth } });
const failed = ref(false);
watch(() => props.src, () => { failed.value = false; });
const initial = computed(() => (props.title.trim()[0] ?? '?').toUpperCase());
</script>

<template>
    <span class="mx-poster">
        <img v-if="src && !failed" :src="src" alt="" loading="lazy" decoding="async" :width="width" :height="poster.height(width)" @error="failed = true">
        <span v-else class="mx-poster-fallback" aria-hidden="true">{{ initial }}</span>
    </span>
</template>
