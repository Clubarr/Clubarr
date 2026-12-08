<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ links: Array, current: String, label: String });
</script>

<template>
    <nav class="cx-tabs" :aria-label="label">
        <Link v-for="link in links" :key="link.id" :href="link.url" class="cx-tab" :aria-current="link.id === current ? 'page' : undefined">
            {{ link.label }}
        </Link>
    </nav>
</template>

