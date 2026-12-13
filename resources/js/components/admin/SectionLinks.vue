<script setup>
defineProps({ label: String, sections: Array });
</script>

<template>
    <nav class="cx-section-links" :aria-label="label">
        <a v-for="section in sections" :key="section.id" :href="'#' + section.id" class="cx-btn">{{ section.label }}</a>
    </nav>
</template>
