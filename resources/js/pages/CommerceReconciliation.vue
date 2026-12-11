<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, items: Array, runs: Array, disputes: Array, canResolve: Boolean, usesTwoFactor: Boolean });
const page = usePage();
const open = ref(null);
const form = useForm({ status: 'resolved', note: '' });
const asking = ref(false);
const findings = { mismatch: 'Provider and Clubarr disagree', missing_local: 'Missing in Clubarr', unmatched_external: 'Unknown provider payment', matched: 'Matched' };
function submit() {
    form.post(`/admin/commerce/reconciliation/${open.value}/resolve`, {
        preserveScroll: true,
        onSuccess: () => { open.value = null; form.reset(); },
        onError: () => {},
    });
}
// The server asks for a fresh confirmation (423); the dialog collects it and the decision is sent again.
function guardedSubmit() { asking.value = true; }
const date = iso => (iso ? new Date(iso).toLocaleString() : '');
</script>

<template>
    <AppShell title="Review queue" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" title="Review queue" description="Payments where the gateway and Clubarr disagree. Nothing here changes an order or access by itself; fix the cause at the gateway, then record what you did." />
        <Notice />
        <Panel :title="t('Open cases')">
            <p v-if="!items.length" class="cx-hint" role="status">{{ t('No open cases. The reconciliation checks every waiting payment and, daily, the paid ones of the last 35 days.') }}</p>
            <div v-else class="cx-table-wrap">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Order') }}</th><th>{{ t('Finding') }}</th><th>{{ t('Clubarr') }}</th><th>{{ t('Gateway') }}</th><th>{{ t('Found') }}</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="item in items" :key="item.id">
                            <td><code>{{ item.order ? item.order.slice(-10) : '—' }}</code><div class="cx-hint">{{ item.total }} {{ item.currency }}</div></td>
                            <td>{{ t(findings[item.finding] ?? item.finding) }}</td>
                            <td>{{ item.localStatus }}</td>
                            <td>{{ item.details?.provider_status }}<span v-if="item.details?.provider_amount_minor !== undefined" class="cx-hint"> · {{ (item.details.provider_amount_minor / 100).toFixed(2) }} {{ item.details.provider_currency }}</span></td>
                            <td class="cx-hint">{{ date(item.createdAt) }}</td>
                            <td><button v-if="canResolve && item.resolvable" type="button" class="cx-btn" @click="open = item.id; form.reset()">{{ t('Close case') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form v-if="open" class="cx-settings-fields rq-form" @submit.prevent="guardedSubmit">
                <label class="cx-field"><span>{{ t('Outcome') }}</span>
                    <select v-model="form.status"><option value="resolved">{{ t('Resolved') }}</option><option value="ignored">{{ t('No action needed') }}</option></select></label>
                <label class="cx-field"><span>{{ t('What was done') }}</span><textarea v-model="form.note" rows="2" maxlength="500" required /></label>
                <small v-if="form.errors.note" class="cx-error">{{ form.errors.note }}</small>
                <div class="rq-actions"><button type="button" class="cx-btn" @click="open = null">{{ t('Cancel') }}</button><button class="cx-btn is-primary" :disabled="form.processing || !form.note">{{ t('Close case') }}</button></div>
            </form>
        </Panel>
        <Panel :title="t('Payment disputes')">
            <p class="cx-hint">{{ t('Sandbox disputes only. The latest 200 observations are shown. Provider actions are not available here yet.') }}</p>
            <p v-if="!disputes?.length" class="cx-hint" role="status">{{ t('No disputes recorded.') }}</p>
            <div v-else class="cx-table-wrap" tabindex="0" role="region" :aria-label="t('Payment disputes')">
                <table class="cx-table">
                    <thead><tr><th scope="col">{{ t('Reference') }}</th><th scope="col">{{ t('Gateway') }}</th><th scope="col">{{ t('Status') }}</th><th scope="col">{{ t('Payment match') }}</th><th scope="col">{{ t('Amount') }}</th><th scope="col">{{ t('Response deadline') }}</th></tr></thead>
                    <tbody><tr v-for="dispute in disputes" :key="dispute.id">
                        <td><code>{{ dispute.reference }}</code></td><td>{{ dispute.gateway }}</td>
                        <td>{{ t(dispute.status) }}</td><td>{{ t(dispute.matchState) }}</td>
                        <td>{{ dispute.amount }} {{ dispute.currency }}</td><td>{{ dispute.responseDueAt ? date(dispute.responseDueAt) : '—' }}</td>
                    </tr></tbody>
                </table>
            </div>
        </Panel>
        <Panel :title="t('Recent checks')">
            <div class="cx-table-wrap"><table class="cx-table">
                <thead><tr><th>{{ t('Scope') }}</th><th>{{ t('Checked') }}</th><th>{{ t('Differences') }}</th><th>{{ t('Errors') }}</th><th>{{ t('Finished') }}</th></tr></thead>
                <tbody><tr v-for="run in runs" :key="run.id"><td>{{ run.scope === 'pending' ? t('Waiting payments') : run.scope === 'subscription' ? t('Subscriptions') : run.scope === 'consistency' ? t('Receipts and promotions') : run.scope === 'disputes' ? t('Payment disputes') : t('Paid, last 35 days') }}</td><td>{{ run.counts?.checked ?? 0 }}</td><td>{{ run.counts?.mismatch ?? 0 }}</td><td>{{ run.counts?.errors ?? 0 }}</td><td class="cx-hint">{{ date(run.finishedAt) }}</td></tr></tbody>
            </table></div>
        </Panel>
        <ReauthDialog :open="asking" url="/admin/reauthenticate" :two-factor="usesTwoFactor" @confirmed="asking = false; submit()" @close="asking = false" />
    </AppShell>
</template>

<style scoped>
.rq-form { margin-top: 1rem; max-width: 36rem; }
.rq-actions { display: flex; justify-content: flex-end; gap: .5rem; }
</style>
