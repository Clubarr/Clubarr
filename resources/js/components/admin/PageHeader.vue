<script setup>
defineProps({ title: String, eyebrow: String, description: String });
</script>

<template>
    <header class="cx-page-header">
        <div>
            <slot name="back" />
            <span v-if="eyebrow" class="cx-eyebrow">{{ eyebrow }}</span>
            <h1>{{ title }}</h1>
            <p v-if="description">{{ description }}</p>
        </div>
        <div v-if="$slots.default" class="cx-actions"><slot /></div>
    </header>
</template>
