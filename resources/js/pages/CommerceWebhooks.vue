<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, events: Object, status: String, failedCount: Number, usesTwoFactor: Boolean });
const filter = ref(props.status);
const pending = ref(null);
const date = iso => (iso ? new Date(iso).toLocaleString() : '—');
const apply = () => router.get('/admin/commerce/webhooks', filter.value ? { status: filter.value } : {}, { preserveState: true, replace: true });
const replay = () => { const e = pending.value; pending.value = null; router.post(`/admin/commerce/webhooks/${e.id}/replay`, {}, { preserveScroll: true }); };
</script>

<template>
    <AppShell title="Webhook inbox" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Webhook inbox')" :description="t('Payment provider events as they arrived. A failed event can be processed again; the result always comes from a fresh check with the provider.')" />
        <Notice />
        <p v-if="$page.props.errors?.event" class="cx-error" role="alert">{{ $page.props.errors.event }}</p>
        <Panel :title="t('Events')" :description="failedCount ? t(':n failed events need attention.', { n: failedCount }) : t('No failed events.')">
            <form class="wh-filter" @submit.prevent="apply">
                <label class="cx-field"><span>{{ t('Status') }}</span>
                    <select v-model="filter"><option value="">{{ t('Any status') }}</option><option value="failed">{{ t('Failed') }}</option><option value="received">{{ t('Waiting') }}</option>
                        <option value="processed">{{ t('Processed') }}</option><option value="ignored">{{ t('Ignored') }}</option></select></label>
                <button class="cx-btn is-primary">{{ t('Filter') }}</button>
            </form>
            <p v-if="!events.data.length" class="cx-hint">{{ t('No events.') }}</p>
            <div v-else class="cx-table-wrap">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Event') }}</th><th>{{ t('Account') }}</th><th>{{ t('Received') }}</th><th>{{ t('Status') }}</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="e in events.data" :key="e.id">
                            <td><code>{{ e.type }}</code></td>
                            <td>{{ e.account ?? '—' }}</td>
                            <td>{{ date(e.receivedAt) }}</td>
                            <td><span class="cx-badge">{{ e.status }}</span> <span class="cx-hint">× {{ e.attempts }}</span><div v-if="e.error" class="cx-hint wh-error">{{ e.error }}</div></td>
                            <td><button v-if="e.replayable" type="button" class="cx-btn" @click="pending = e">{{ t('Process again') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="events.last_page > 1" class="cx-actions" :aria-label="t('Event pages')">
                <Link v-if="events.prev_page_url" class="cx-btn" :href="events.prev_page_url">{{ t('Previous') }}</Link>
                <span>{{ events.current_page }} / {{ events.last_page }}</span>
                <Link v-if="events.next_page_url" class="cx-btn" :href="events.next_page_url">{{ t('Next') }}</Link>
            </nav>
        </Panel>
        <ReauthDialog :open="pending !== null" url="/admin/reauthenticate" :two-factor="usesTwoFactor" @confirmed="replay" @close="pending = null" />
    </AppShell>
</template>

<style scoped>
.wh-filter { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; margin-bottom: 1rem; }
.wh-error { max-width: 28rem; overflow-wrap: anywhere; }
</style>
