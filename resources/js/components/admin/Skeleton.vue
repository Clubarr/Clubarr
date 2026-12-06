<script setup>
defineProps({ lines: { type: Number, default: 3 }, label: { type: String, default: 'Loading…' } });
</script>

<template>
    <div class="cx-skeleton-block" role="status" :aria-label="label">
        <span v-for="n in lines" :key="n" class="cx-skeleton" :style="{ width: `${100 - ((n * 17) % 45)}%` }" />
    </div>
</template>
