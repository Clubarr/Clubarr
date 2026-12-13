<script setup>
import { swatchColor } from '../../../theme/swatch.js';
defineProps({ value: String });
</script>

<template>
    <span class="theme-color-swatch" :style="swatchColor(value)" aria-hidden="true" />
</template>

<style scoped src="../../../theme/components/admin/ThemeColorSwatch.css"></style>
