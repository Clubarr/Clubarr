<script setup>
import { emptyIcon } from '../../../theme/icons.js';

defineProps({ title: { type: String, required: true }, body: String, compact: Boolean, icon: { type: [Object, Function], default: () => emptyIcon } });
</script>

<template>
    <div class="mx-empty" :class="{ 'mx-empty--compact': compact }">
        <component :is="icon" aria-hidden="true" />
        <strong>{{ title }}</strong>
        <p v-if="body">{{ body }}</p>
        <div v-if="$slots.default" class="mx-empty-actions"><slot /></div>
    </div>
</template>
