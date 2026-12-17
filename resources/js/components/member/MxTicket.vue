<script setup>
import { defaults } from '../../../theme/geometry.js';
// The ticket stub: membership at a glance. The stub on the right holds one
// number (days left, servers, …); the tone says how things stand.
defineProps({
    title: { type: String, required: true },
    tone: { type: String, default: defaults.ticketTone }, // accent | muted | warn | fail
    stub: [String, Number],
    stubLabel: String,
    level: { type: Number, default: 2 },
});
</script>

<template>
    <article class="mx-ticket" :class="tone === 'accent' ? null : `is-${tone}`">
        <div class="mx-ticket-main">
            <component :is="`h${level}`">{{ title }}</component>
            <slot />
            <div v-if="$slots.actions" class="mx-ticket-actions"><slot name="actions" /></div>
        </div>
        <div v-if="stub !== undefined && stub !== null" class="mx-ticket-stub">
            <strong>{{ stub }}</strong>
            <span v-if="stubLabel">{{ stubLabel }}</span>
        </div>
    </article>
</template>
