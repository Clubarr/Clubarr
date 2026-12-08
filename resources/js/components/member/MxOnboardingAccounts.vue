<script setup>
import { computed } from 'vue';
import { ArrowRight, CheckCircle, Clock, CircleAlert } from 'lucide-vue-next';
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
            <Link v-if="accessUrl" class="mx-btn mx-btn-small" :href="accessUrl">{{ t('My access') }}<ArrowRight :size="16" aria-hidden="true" /></Link>
        </div>
        <div v-if="accounts.length" class="mx-onboard-counts">
            <span><CheckCircle :size="17" aria-hidden="true" />{{ t(':count ready', { count: ready }) }}</span>
            <span><Clock :size="17" aria-hidden="true" />{{ t(':count awaiting activation', { count: pending }) }}</span>
            <span><CircleAlert :size="17" aria-hidden="true" />{{ t(':count unavailable', { count: unavailable }) }}</span>
        </div>
        <p v-if="pending" class="mx-muted mx-small">{{ t('Finish the remaining server setup in My access, then check access again.') }}</p>
        <p v-if="unavailable" class="mx-muted mx-small">{{ t('Some server access is unavailable. Check My access or ask your club for help.') }}</p>
    </section>
</template>

<style scoped>
.mx-onboard-summary { display: grid; gap: .75rem; min-width: 0; }
.mx-onboard-top { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: .65rem; }
.mx-onboard-top > * { min-width: 0; overflow-wrap: anywhere; }
.mx-onboard-counts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .45rem; }
.mx-onboard-counts span { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; min-width: 0; padding: .6rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); font-size: .8rem; overflow-wrap: anywhere; }
.mx-onboard-counts svg { flex-shrink: 0; }
@media (max-width: 420px) { .mx-onboard-counts { grid-template-columns: minmax(0, 1fr); } }
</style>
