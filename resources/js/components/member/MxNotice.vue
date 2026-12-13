<script setup>
import { statusIcon } from '../../../theme/icons.js';

defineProps({ tone: { type: String, default: 'info' }, title: String });
</script>

<template>
    <div class="mx-notice" :class="`is-${tone}`" :role="tone === 'fail' ? 'alert' : undefined">
        <component :is="statusIcon(tone)" aria-hidden="true" />
        <div class="mx-notice-body">
            <strong v-if="title">{{ title }}</strong>
            <div v-if="$slots.default"><slot /></div>
            <div v-if="$slots.actions" class="mx-notice-actions"><slot name="actions" /></div>
        </div>
    </div>
</template>
