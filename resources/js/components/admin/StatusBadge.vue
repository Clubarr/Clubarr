<script setup>
import { StatusGlyph } from '../../../theme/icons.js';
import { statusLabel } from '../../support/format.js';

// Status is never colour alone: an icon and a word go with it.
defineProps({ status: { type: String, default: 'off' }, label: String });
</script>

<template>
    <span class="cx-status" :class="`is-${status}`"><StatusGlyph :role="status" fallback="inactive" data-icon-role="metadata" />{{ label ?? statusLabel(status) }}</span>
</template>
