<script setup>
import { CircleAlert, CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Info } from 'lucide-vue-next';
import { computed } from 'vue';
import { mark, t } from '../../support/i18n.js';

// A status is never colour alone: it always has an icon and a word.
const props = defineProps({ status: { type: String, required: true }, label: String });
const STATES = {
    active: ['ok', CircleCheck, mark('Active')],
    ok: ['ok', CircleCheck, mark('Working')],
    ready: ['ok', CircleCheck, mark('Ready')],
    pending: ['warn', Clock, mark('Waiting for you')],
    waiting: ['info', Clock, mark('Waiting')],
    processing: ['info', CircleDashed, mark('In progress')],
    warn: ['warn', CircleAlert, mark('Needs attention')],
    expired: ['fail', CircleX, mark('Expired')],
    fail: ['fail', CircleX, mark('Not working')],
    declined: ['fail', CircleX, mark('Declined')],
    inactive: ['off', CircleMinus, mark('Paused')],
    unavailable: ['off', CircleMinus, mark('Unavailable')],
    info: ['info', Info, mark('Information')],
};
const state = computed(() => STATES[props.status] ?? STATES.info);
</script>

<template>
    <span class="mx-status" :class="`is-${state[0]}`"><component :is="state[1]" :size="14" aria-hidden="true" />{{ label ?? t(state[2]) }}</span>
</template>
