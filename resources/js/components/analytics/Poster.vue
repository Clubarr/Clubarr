<script setup>
import { poster } from '../../../theme/geometry.js';
import { ref } from 'vue';
import { initials } from '../../support/format.js';

// A poster through Clubarr, or the title's initials when there is none or it fails.
defineProps({ src: String, name: String, size: { type: String, default: poster.analyticsSize } });
const broken = ref(false);
</script>

<template>
    <span class="ca-poster" :class="`is-${size}`" aria-hidden="true">
        <img v-if="src && !broken" :src="src" alt="" loading="lazy" @error="broken = true">
        <span v-else>{{ initials(name) || '?' }}</span>
    </span>
</template>
