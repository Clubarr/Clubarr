<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';
import Tabs from './Tabs.vue';

const props = defineProps({ urls: Object, current: String });
const page = usePage();
const tabs = computed(() => [
    { key: 'request-queue', label: t('Request queue'), count: page.props.navigationBadges?.['request-settings'], url: page.props.adminNavigation ? page.props.adminNavigation.links?.['request-queue'] : props.urls?.requestQueue },
    { key: 'request-settings', label: t('Request settings'), url: page.props.adminNavigation ? page.props.adminNavigation.links?.['request-settings'] : props.urls?.requestSettings },
    { key: 'analytics-requests', label: t('Request analytics'), url: page.props.adminNavigation?.links?.['analytics-requests'] },
].filter(item => item.url));
</script>

<template><Tabs v-if="tabs.length > 1" :tabs="tabs" :active="current" :label="t('Requests')" /></template>
