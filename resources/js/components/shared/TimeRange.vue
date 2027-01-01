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

<style scoped src="../../../theme/components/shared/TimeRange.css"></style>
