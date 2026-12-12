<script setup>
import StatusBadge from './StatusBadge.vue';
import { t } from '../../support/i18n.js';

defineProps({ state: String });
</script>

<template>
    <StatusBadge v-if="state === 'failed'" status="fail" :label="t('Failed')" />
    <StatusBadge v-else-if="state === 'disabled'" status="off" :label="t('Disabled')" />
    <StatusBadge v-else-if="state === 'enabled'" status="ok" :label="t('Enabled')" />
</template>
