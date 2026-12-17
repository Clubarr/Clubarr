<script setup>
import { computed } from 'vue';
import { ArrowRight, CheckCircle, Clock, CircleAlert } from '../../../theme/icons.js';
import { Link } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';

const props = defineProps({ accounts: { type: Array, default: () => [] }, accessUrl: String });
const ready = computed(() => props.accounts.filter(account => account.ready).length);
const pending = computed(() => props.accounts.filter(account => account.setup === 'pending').length);
const unavailable = computed(() => props.accounts.length - ready.value - pending.value);
</script>

<template>
    <section class="mx-card mx-onboard-summary" :aria-label="t('Server setup')">
        <div class="mx-onboard-top">
            <div><h2>{{ t('Server setup') }}</h2><p class="mx-muted mx-small">{{ accounts.length ? t(':ready of :total servers ready', { ready, total: accounts.length }) : t('No server accounts yet. Open your invitation link to get one.') }}</p></div>
            <Link v-if="accessUrl" class="mx-btn mx-btn-small" :href="accessUrl">{{ t('My access') }}<ArrowRight data-icon-role="action" aria-hidden="true" /></Link>
        </div>
        <div v-if="accounts.length" class="mx-onboard-counts">
            <span><CheckCircle data-icon-role="feedback" aria-hidden="true" />{{ t(':count ready', { count: ready }) }}</span>
            <span><Clock data-icon-role="feedback" aria-hidden="true" />{{ t(':count awaiting activation', { count: pending }) }}</span>
            <span><CircleAlert data-icon-role="feedback" aria-hidden="true" />{{ t(':count unavailable', { count: unavailable }) }}</span>
        </div>
        <p v-if="pending" class="mx-muted mx-small">{{ t('Finish the remaining server setup in My access, then check access again.') }}</p>
        <p v-if="unavailable" class="mx-muted mx-small">{{ t('Some server access is unavailable. Check My access or ask your club for help.') }}</p>
    </section>
</template>

<style scoped src="../../../theme/components/member/MxOnboardingAccounts.css"></style>
