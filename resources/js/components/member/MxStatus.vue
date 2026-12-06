<script setup>
import { CircleAlert, CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Info } from 'lucide-vue-next';
import { computed } from 'vue';
import { t } from '../../support/i18n.js';

// A status is never colour alone: it always has an icon and a word.
const props = defineProps({ status: { type: String, required: true }, label: String });
const STATES = {
    active: ['ok', CircleCheck, 'Active'],
    ok: ['ok', CircleCheck, 'Working'],
    ready: ['ok', CircleCheck, 'Ready'],
    pending: ['warn', Clock, 'Waiting for you'],
    waiting: ['info', Clock, 'Waiting'],
    processing: ['info', CircleDashed, 'In progress'],
    warn: ['warn', CircleAlert, 'Needs attention'],
    expired: ['fail', CircleX, 'Expired'],
    fail: ['fail', CircleX, 'Not working'],
    declined: ['fail', CircleX, 'Declined'],
    inactive: ['off', CircleMinus, 'Paused'],
    unavailable: ['off', CircleMinus, 'Unavailable'],
    info: ['info', Info, 'Information'],
};
const state = computed(() => STATES[props.status] ?? STATES.info);
</script>

<template>
    <span class="mx-status" :class="`is-${state[0]}`"><component :is="state[1]" :size="14" aria-hidden="true" />{{ label ?? t(state[2]) }}</span>
</template>
