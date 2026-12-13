<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { communityTabs } from '../../support/communityV2.js';
import { t } from '../../support/i18n.js';

const props = defineProps({ urls: Object, portal: Object, active: String });
const tabs = computed(() => communityTabs(props.urls, props.portal));
</script>

<template>
    <nav class="community-tabs" :aria-label="t('Community navigation')">
        <Link v-for="tab in tabs" :key="tab.key" :href="tab.url" class="community-tab" :aria-current="active === tab.key ? 'page' : undefined">{{ t(tab.label) }}</Link>
    </nav>
</template>

<style scoped src="../../../theme/components/member/CommunityTabs.css"></style>
