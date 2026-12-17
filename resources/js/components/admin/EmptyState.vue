<script setup>
import { emptyIcon } from '../../../theme/icons.js';

defineProps({ title: String, text: String, icon: { type: [Object, Function], default: () => emptyIcon } });
</script>

<template>
    <div class="cx-empty">
        <component :is="icon" data-icon-role="empty" aria-hidden="true" />
        <strong>{{ title }}</strong>
        <p v-if="text">{{ text }}</p>
        <slot />
    </div>
</template>
