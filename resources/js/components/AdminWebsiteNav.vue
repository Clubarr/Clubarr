<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ sections: Array, current: String });
</script>

<template>
    <nav class="row-actions website-nav" aria-label="Website administration">
        <Link v-for="section in sections" :key="section.key" :href="section.url" class="button"
            :class="section.key === current ? 'primary' : 'secondary'" :aria-current="section.key === current ? 'page' : undefined">{{ section.label }}</Link>
    </nav>
</template>

<style scoped>
.website-nav { justify-content: flex-start; border-bottom: 1px solid var(--line); padding-bottom: .85rem; }
</style>
