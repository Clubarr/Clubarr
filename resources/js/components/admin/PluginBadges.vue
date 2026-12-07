<script setup>
import { mark, t } from '../../support/i18n.js';
import StatusBadge from './StatusBadge.vue';

defineProps({ state: String, verified: Boolean, type: String });
const states = { enabled: ['ok', mark('On')], disabled: ['off', mark('Off')], failed: ['fail', mark('Failed')] };
const types = { extension: mark('Extension'), theme: mark('Theme'), language: mark('Language pack') };
</script>

<template>
    <span class="cx-chips">
        <StatusBadge v-if="state" :status="states[state]?.[0] ?? 'off'" :label="t(states[state]?.[1] ?? state)" />
        <StatusBadge :status="verified ? 'ok' : 'warn'" :label="verified ? t('Verified') : t('Unverified')" />
        <span v-if="type" class="cx-chip">{{ t(types[type] ?? type) }}</span>
    </span>
</template>
