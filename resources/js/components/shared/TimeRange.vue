<script setup>
const props = defineProps({
    modelValue: { type: String, default: 'month' },
    ranges: { type: Array, default: () => ['week', 'month', 'year'] },
    source: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

function select(range) {
    emit('update:modelValue', range);
}
</script>

<template>
    <div class="time-range">
        <div class="time-range-controls" role="group" aria-label="Time range">
            <button
                v-for="range in ranges"
                :key="range"
                type="button"
                class="time-range-btn"
                :class="{ active: modelValue === range }"
                @click="select(range)"
            >
                {{ range }}
            </button>
        </div>
        <p v-if="source" class="time-range-source">{{ source }}</p>
    </div>
</template>

<style scoped>
.time-range { display: flex; flex-direction: column; gap: 0.35rem; }
.time-range-controls { display: inline-flex; gap: 0.25rem; }
.time-range-btn {
    padding: 0.3rem 0.7rem;
    border: 1px solid var(--border, #333);
    border-radius: var(--v3-radius, 6px);
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 0.8rem;
    cursor: pointer;
}
.time-range-btn.active {
    background: var(--accent-soft, #222);
    border-color: var(--accent, #555);
}
.time-range-source { margin: 0; font-size: 0.75rem; opacity: 0.7; }
@media (max-width: 640px) {
    .time-range-controls { flex-wrap: wrap; }
}
</style>
