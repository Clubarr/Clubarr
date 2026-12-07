<script setup>
import { Link } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';

defineProps({ urls: Object, active: String });
</script>

<template>
    <nav class="cx-tabs" :aria-label="t('Security')">
        <Link class="cx-tab" :href="urls.security" :aria-current="active === 'events' ? 'page' : undefined">{{ t('Events') }}</Link>
        <Link class="cx-tab" :href="urls.securityHistory" :aria-current="active === 'history' ? 'page' : undefined">{{ t('Enforcement history') }}</Link>
        <Link class="cx-tab" :href="urls.policies" :aria-current="active === 'policies' ? 'page' : undefined">{{ t('Policies') }}</Link>
        <Link class="cx-tab" :href="urls.securitySettings" :aria-current="active === 'settings' ? 'page' : undefined">{{ t('Settings') }}</Link>
    </nav>
</template>
