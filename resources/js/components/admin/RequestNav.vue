<script setup>
import { computed } from 'vue';
import { t } from '../../support/i18n.js';
import Tabs from './Tabs.vue';

const props = defineProps({ urls: Object, current: String });
const tabs = computed(() => [
    { key: 'request-queue', label: t('Request queue'), url: props.urls?.requestQueue },
    { key: 'request-settings', label: t('Request settings'), url: props.urls?.requestSettings },
    { key: 'analytics-requests', label: t('Request analytics'), url: props.urls?.analyticsRequests },
].filter(item => item.url));
</script>

<template><Tabs v-if="tabs.length > 1" :tabs="tabs" :active="current" :label="t('Requests')" /></template>
