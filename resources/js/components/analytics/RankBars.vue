<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Meter from '../admin/Meter.vue';

/** A ranked list with a bar scaled to the largest. items: [{ label, value, text, sub?, href? }] */
const props = defineProps({ items: Array });
const max = computed(() => Math.max(1, ...props.items.map(i => i.value)));
</script>

<template>
    <ol class="ca-bars">
        <li v-for="i in items" :key="i.label" class="ca-bar">
            <span><b><component :is="i.href ? Link : 'span'" :href="i.href" :class="i.href ? 'cx-link' : null">{{ i.label }}</component></b><small>{{ i.text }}</small></span>
            <Meter :value="i.value" :max="max" :label="i.label" />
            <small v-if="i.sub" class="cx-hint">{{ i.sub }}</small>
        </li>
    </ol>
</template>
