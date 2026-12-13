<script setup>
import { statusIcon } from '../../../theme/icons.js';
import { computed } from 'vue';
import { mark, t } from '../../support/i18n.js';

// A status is never colour alone: it always has an icon and a word.
const props = defineProps({ status: { type: String, required: true }, label: String });
const STATES = {
    active: ['ok', 'check', mark('Active')],
    ok: ['ok', 'check', mark('Working')],
    ready: ['ok', 'check', mark('Ready')],
    pending: ['warn', 'waiting', mark('Waiting for you')],
    waiting: ['info', 'waiting', mark('Waiting')],
    processing: ['info', 'processing', mark('In progress')],
    warn: ['warn', 'alert', mark('Needs attention')],
    expired: ['fail', 'fail', mark('Expired')],
    fail: ['fail', 'fail', mark('Not working')],
    declined: ['fail', 'fail', mark('Declined')],
    inactive: ['off', 'inactive', mark('Paused')],
    unavailable: ['off', 'inactive', mark('Unavailable')],
    info: ['info', 'info', mark('Information')],
};
const state = computed(() => Object.hasOwn(STATES, props.status) ? STATES[props.status] : STATES.info);
</script>

<template>
    <span class="mx-status" :class="`is-${state[0]}`"><component :is="statusIcon(state[1])" aria-hidden="true" />{{ label ?? t(state[2]) }}</span>
</template>
