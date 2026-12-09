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

<style scoped>
.community-tabs { display: flex; flex-wrap: wrap; gap: .4rem; border-bottom: 1px solid var(--mx-line); padding-bottom: .65rem; }
.community-tab { flex: 0 1 auto; display: flex; align-items: center; justify-content: center; padding: .5rem 1rem; min-height: 2.75rem; border: 1px solid transparent; border-radius: var(--mx-radius-sm); color: var(--mx-text); text-decoration: none; font-weight: 600; }
.community-tab[aria-current="page"] { color: var(--mx-accent-text); background: var(--mx-accent-soft); border-color: var(--mx-accent); }
.community-tab:hover { border-color: var(--mx-line); }
@media (max-width: 600px) { .community-tab { flex: 1 1 7rem; } }
</style>
