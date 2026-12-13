<script setup>
import { statusIcon } from '../../../theme/icons.js';
import { computed } from 'vue';
import { statusLabel } from '../../support/format.js';

// Status is never colour alone: an icon and a word go with it.
const props = defineProps({ status: { type: String, default: 'off' }, label: String });
const icon = computed(() => statusIcon(props.status, 'inactive'));
</script>

<template>
    <span class="cx-status" :class="`is-${status}`"><component :is="icon" data-icon-role="metadata" aria-hidden="true" />{{ label ?? statusLabel(status) }}</span>
</template>
