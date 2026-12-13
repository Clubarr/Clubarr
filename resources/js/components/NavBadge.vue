<script setup>
defineProps({ count: Number, label: { type: String, default: 'items needing attention' } });
</script>

<template>
    <span v-if="count > 0" class="nav-badge">
        <span aria-hidden="true">{{ count > 99 ? '99+' : count }}</span>
        <span class="sr-only">{{ count }} {{ label }}</span>
    </span>
</template>
