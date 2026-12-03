<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ links: Array, current: String, label: String });
</script>

<template>
    <nav class="section-nav inline" :aria-label="label">
        <Link v-for="link in links" :key="link.id" :href="link.url" class="button"
            :class="link.id === current ? 'primary' : 'secondary'" :aria-current="link.id === current ? 'page' : undefined">
            {{ link.label }}
        </Link>
    </nav>
</template>

<style scoped>
.section-nav { margin-block: 0 1.2rem; }
</style>
