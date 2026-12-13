<script setup>
import { Link } from '@inertiajs/vue3';

// Tabs that are links: each tab is its own address, so back and reload work.
defineProps({ tabs: Array, active: String, label: { type: String, default: 'Sections' } });
</script>

<template>
    <nav class="cx-tabs" :aria-label="label">
        <Link v-for="tab in tabs" :key="tab.key" class="cx-tab" :href="tab.url" preserve-scroll :aria-current="tab.key === active ? 'page' : undefined">
            <component :is="tab.icon" v-if="tab.icon" data-icon-role="inline" aria-hidden="true" />{{ tab.label }}
            <span v-if="tab.count" class="cx-nav-count">{{ tab.count }}</span>
        </Link>
    </nav>
</template>
