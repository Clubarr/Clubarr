<script setup>
import { computed } from 'vue';
import { t } from '../../support/i18n.js';
import Tabs from '../admin/Tabs.vue';

// Sub-navigation across Insights: only the places the server sent a link for.
const props = defineProps({ urls: Object, current: String });
const ALL = [
    ['analytics', 'Overview', 'analytics'], ['analytics-live', 'Live', 'live'], ['analytics-members', 'Members', 'analyticsMembers'], ['analytics-servers', 'Servers', 'analyticsServers'],
    ['analytics-requests', 'Requests', 'analyticsRequests'], ['analytics-automation', 'Automation', 'analyticsAutomation'], ['alert-center', 'Alerts', 'alertCenter'], ['reports', 'Reports', 'reports'],
];
const tabs = computed(() => ALL.filter(([, , url]) => props.urls?.[url]).map(([key, label, url]) => ({ key, label: t(label), url: props.urls[url] })));
</script>

<template><Tabs v-if="tabs.length > 1" :tabs="tabs" :active="current" :label="t('Insights')" /></template>
