<script setup>
import { computed, ref } from 'vue';

// A poster that never shows a broken image: no address, or one that fails, shows the title's initial.
const props = defineProps({ src: String, title: { type: String, required: true }, width: { type: Number, default: 160 } });
const failed = ref(false);
const initial = computed(() => (props.title.trim()[0] ?? '?').toUpperCase());
</script>

<template>
    <span class="mx-poster">
        <img v-if="src && !failed" :src="src" alt="" loading="lazy" decoding="async" :width="width" :height="Math.round(width * 1.5)" @error="failed = true">
        <span v-else class="mx-poster-fallback" aria-hidden="true">{{ initial }}</span>
    </span>
</template>
