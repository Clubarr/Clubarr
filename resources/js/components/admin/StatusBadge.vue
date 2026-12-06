<script setup>
import { CircleAlert, CircleCheck, CircleMinus, CircleX, Info } from 'lucide-vue-next';
import { computed } from 'vue';
import { statusLabel } from '../../support/format.js';

// Status is never colour alone: an icon and a word go with it.
const props = defineProps({ status: { type: String, default: 'off' }, label: String });
const icons = { ok: CircleCheck, warn: CircleAlert, fail: CircleX, info: Info, off: CircleMinus };
const icon = computed(() => icons[props.status] ?? CircleMinus);
</script>

<template>
    <span class="cx-status" :class="`is-${status}`"><component :is="icon" :size="13" aria-hidden="true" />{{ label ?? statusLabel(status) }}</span>
</template>
