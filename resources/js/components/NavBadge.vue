<script setup>
defineProps({ count: Number, label: { type: String, default: 'items needing attention' } });
</script>

<template>
    <span v-if="count > 0" class="nav-badge">
        <span aria-hidden="true">{{ count > 99 ? '99+' : count }}</span>
        <span class="sr-only">{{ count }} {{ label }}</span>
    </span>
</template>

<style scoped>
.nav-badge { display: inline-grid; place-items: center; min-width: 1.4rem; min-height: 1.4rem; padding: 0 .25rem; border: 1px solid currentColor; border-radius: 999px; background: var(--accent); color: var(--on-accent); font-size: .75rem; font-weight: 750; line-height: 1; }
</style>
