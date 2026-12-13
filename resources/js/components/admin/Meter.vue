<script setup>
import { meter } from '../../../theme/measurements.js';
import { computed } from 'vue';

const props = defineProps({ value: { type: Number, default: 0 }, max: { type: Number, default: 100 }, label: String, warn: Number, fail: Number });
const percent = computed(() => Math.max(0, Math.min(100, props.max ? (props.value / props.max) * 100 : 0)));
const tone = computed(() => (props.fail !== undefined && percent.value >= props.fail ? 'is-fail' : props.warn !== undefined && percent.value >= props.warn ? 'is-warn' : null));
</script>

<template>
    <div class="cx-meter" :class="tone" role="meter" :aria-valuenow="Math.round(percent)" aria-valuemin="0" aria-valuemax="100" :aria-label="label">
        <span :style="meter(percent)" />
    </div>
</template>
