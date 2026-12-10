<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';
import { statusLabel, every } from '../support/subscriptions.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, subscriptions: Object, filters: Object, statuses: Array,
    canManage: Boolean, cancelReasons: String, reauthUrl: String, usesTwoFactor: Boolean,
});
const page = usePage();
const filter = reactive({ ...props.filters });
function apply() {
    router.get('/admin/commerce/subscriptions', Object.fromEntries(Object.entries(filter).filter(([, v]) => v !== '' && v !== false)), { preserveState: true, replace: true });
}
const reasons = useForm({ reasons: props.cancelReasons });
const asking = ref(false);
const saveReasons = () => reasons.post('/admin/commerce/subscriptions/reasons', { preserveScroll: true });
const date = iso => (iso ? new Date(iso).toLocaleDateString() : '—');
</script>

<template>
    <AppShell title="Subscriptions" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Subscriptions')" :description="t('Provider-managed plans. Member details are masked; access follows verified payments only.')" />
        <Notice />
        <Panel :title="t('All subscriptions')">
            <form class="sx-filters" role="search" @submit.prevent="apply">
                <label class="cx-field"><span>{{ t('Search') }}</span><input v-model.trim="filter.q" type="search" maxlength="100" :placeholder="t('Plan, subscription or provider reference')" /></label>
                <label class="cx-field"><span>{{ t('Status') }}</span>
                    <select v-model="filter.status"><option value="">{{ t('Any status') }}</option><option v-for="s in statuses" :key="s" :value="s">{{ statusLabel(s) }}</option></select></label>
                <label class="sx-check"><input v-model="filter.cancelling" type="checkbox" /> {{ t('Ends at period end') }}</label>
                <button class="cx-btn is-primary">{{ t('Filter') }}</button>
            </form>
            <div class="cx-table-wrap">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Plan') }}</th><th>{{ t('Member') }}</th><th>{{ t('Status') }}</th><th>{{ t('Amount') }}</th><th>{{ t('Period ends') }}</th><th>{{ t('Gateway') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="s in subscriptions.data" :key="s.id">
                            <td><Link :href="s.url">{{ s.plan }}</Link><div class="cx-hint"><code>{{ s.id.slice(-8) }}</code></div></td>
                            <td>{{ s.member }}</td>
                            <td><span class="cx-badge">{{ statusLabel(s.status) }}</span>
                                <div v-if="s.cancelAtPeriodEnd" class="cx-hint">{{ t('Ends at period end') }}</div>
                                <div v-if="s.scheduledChange" class="cx-hint">{{ t('Plan change scheduled') }}</div></td>
                            <td>{{ s.amount }} {{ s.currency }} <span class="cx-hint">{{ every(s) }}</span></td>
                            <td>{{ date(s.periodEnd) }}</td>
                            <td>{{ s.gateway }}</td>
                        </tr>
                        <tr v-if="!subscriptions.data.length"><td colspan="6">{{ t('No subscriptions match.') }}</td></tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="subscriptions.last_page > 1" class="cx-actions" :aria-label="t('Subscription pages')">
                <Link v-if="subscriptions.prev_page_url" class="cx-btn" :href="subscriptions.prev_page_url">{{ t('Previous') }}</Link>
                <span>{{ subscriptions.current_page }} / {{ subscriptions.last_page }}</span>
                <Link v-if="subscriptions.next_page_url" class="cx-btn" :href="subscriptions.next_page_url">{{ t('Next') }}</Link>
            </nav>
        </Panel>
        <Panel v-if="canManage" :title="t('Cancellation reasons')" :description="t('Members can pick one when they cancel. One reason per line; leave empty for the built-in list.')">
            <form class="sx-reasons" @submit.prevent="asking = true">
                <label class="cx-field"><span>{{ t('Reasons') }}</span><textarea v-model="reasons.reasons" rows="5" maxlength="2000" /></label>
                <small v-if="reasons.errors.reasons" class="cx-error">{{ reasons.errors.reasons }}</small>
                <div><button class="cx-btn is-primary" :disabled="reasons.processing">{{ t('Save reasons') }}</button></div>
            </form>
        </Panel>
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="asking = false; saveReasons()" @close="asking = false" />
    </AppShell>
</template>

<style scoped>
.sx-filters { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; margin-bottom: 1rem; }
.sx-filters .cx-field { flex: 1 1 12rem; }
.sx-check { display: flex; align-items: center; gap: .4rem; min-height: 2.5rem; }
.sx-reasons { display: grid; gap: .6rem; max-width: 36rem; }
</style>
