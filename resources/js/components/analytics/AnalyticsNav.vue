<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';
import Tabs from '../admin/Tabs.vue';

// Sub-navigation across Insights: only the places the server sent a link for.
const props = defineProps({ urls: Object, current: String });
const page = usePage();
const ALL = [
    ['analytics', 'Overview', 'analytics'], ['analytics-live', 'Live', 'live'], ['analytics-members', 'Members', 'analyticsMembers'], ['analytics-servers', 'Servers', 'analyticsServers'],
    ['admin-statistics', 'Statistics', 'adminStatistics'], ['analytics-requests', 'Requests', 'analyticsRequests'], ['analytics-automation', 'Automation', 'analyticsAutomation'], ['alert-center', 'Alerts', 'alertCenter'], ['reports', 'Reports', 'reports'],
];
const tabs = computed(() => ALL.map(([key, label, url]) => ({ key, label: t(label), url: page.props.adminNavigation ? page.props.adminNavigation.links?.[key] : props.urls?.[url] })).filter(item => item.url));
</script>

<template><Tabs v-if="tabs.length > 1" :tabs="tabs" :active="current" :label="t('Insights')" /></template>
