<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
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
const selectedDispute = ref(null);
const action = ref('accept');
const explanation = ref('');
const confirmed = ref(false);
const acting = ref(false);
const actionReauth = ref(false);
const actionError = ref('');
const actionBlocked = ref(false);
const actionResult = ref('');
function openDispute(dispute) {
    selectedDispute.value = dispute;
    action.value = 'accept';
    explanation.value = '';
    confirmed.value = false;
    actionError.value = '';
    actionResult.value = '';
    actionBlocked.value = false;
}
function closeDispute() {
    if (acting.value) return;
    selectedDispute.value = null;
    explanation.value = '';
    confirmed.value = false;
    actionReauth.value = false;
}
async function submitDispute() {
    if (!selectedDispute.value?.canAct || !confirmed.value || acting.value || actionBlocked.value || (action.value === 'evidence' && !explanation.value.trim())) return;
    acting.value = true;
    actionError.value = '';
    try {
        const response = await fetch(`/admin/commerce/reconciliation/disputes/${selectedDispute.value.id}/action`, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify({ action: action.value, revision: selectedDispute.value.revision, confirmed: true, explanation: action.value === 'evidence' ? explanation.value : null }),
        });
        if (response.status === 423) {
            actionReauth.value = true;
            return;
        }
        if (!response.ok) throw new Error('Review required');
        const result = await response.json();
        if (result.status !== 'observed') throw new Error('Review required');
        explanation.value = '';
        selectedDispute.value = null;
        actionResult.value = t('Provider response recorded. The review queue will process the new state.');
        router.reload({ only: ['disputes', 'items', 'runs'] });
    } catch {
        actionError.value = t('The dispute action was not confirmed. Do not retry. Refresh and review the case.');
        actionBlocked.value = true;
        explanation.value = '';
    } finally {
        acting.value = false;
    }
}
const date = iso => (iso ? new Date(iso).toLocaleString() : '');
</script>

<template>
    <AppShell title="Review queue" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" title="Review queue" description="Payments where the gateway and Clubarr disagree. Nothing here changes an order or access by itself; fix the cause at the gateway, then record what you did." />
        <Notice />
        <Panel :title="t('Open cases')">
            <p v-if="!items.length" class="cx-hint" role="status">{{ t('No open cases. Reconciliation checks waiting and recently settled payments and searches for late captures where supported.') }}</p>
            <div v-else class="cx-table-wrap" tabindex="0" role="region" :aria-label="t('Open cases')">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Order') }}</th><th>{{ t('Finding') }}</th><th>{{ t('Clubarr') }}</th><th>{{ t('Gateway') }}</th><th>{{ t('Found') }}</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="item in items" :key="item.id">
                            <td><code>{{ item.order ? item.order.slice(-10) : '—' }}</code><div class="cx-hint">{{ item.total }} {{ item.currency }}</div></td>
                            <td>
                                {{ item.kind === 'late_capture' ? t('Payment received after order expiry or failure') : t(findings[item.finding] ?? item.finding) }}
                                <p v-if="item.kind === 'late_capture'" class="cx-hint">{{ t('Payment must be reconciled before this case can be closed. No access was granted.') }}</p>
                            </td>
                            <td>{{ item.localStatus }}</td>
                            <td>{{ item.details?.provider_status }}<span v-if="item.providerAmount !== null" class="cx-hint"> · {{ item.providerAmount }} {{ item.details.provider_currency }}</span></td>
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
            <p class="cx-hint">{{ t('Sandbox disputes only. The latest 200 observations are shown. Actions require a verified payment match and fresh confirmation.') }}</p>
            <p v-if="!disputes?.length" class="cx-hint" role="status">{{ t('No disputes recorded.') }}</p>
            <div v-else class="cx-table-wrap" tabindex="0" role="region" :aria-label="t('Payment disputes')">
                <table class="cx-table">
                    <thead><tr><th scope="col">{{ t('Reference') }}</th><th scope="col">{{ t('Gateway') }}</th><th scope="col">{{ t('Status') }}</th><th scope="col">{{ t('Payment match') }}</th><th scope="col">{{ t('Amount') }}</th><th scope="col">{{ t('Response deadline') }}</th><th scope="col">{{ t('Actions') }}</th></tr></thead>
                    <tbody><tr v-for="dispute in disputes" :key="dispute.id">
                        <td><code>{{ dispute.reference }}</code></td><td>{{ dispute.gateway }}</td>
                        <td>{{ t(dispute.status) }}</td><td>{{ t(dispute.matchState) }}</td>
                        <td>{{ dispute.amount }} {{ dispute.currency }}</td><td>{{ dispute.responseDueAt ? date(dispute.responseDueAt) : '—' }}</td>
                        <td><button v-if="dispute.canAct" type="button" class="cx-btn" :disabled="acting || actionBlocked" @click="openDispute(dispute)">{{ t('Respond to dispute') }}</button></td>
                    </tr></tbody>
                </table>
            </div>
        </Panel>
        <p v-if="actionResult" class="cx-hint" role="status">{{ actionResult }}</p>
        <Panel v-if="selectedDispute" :title="t('Respond to dispute')" :description="selectedDispute.reference">
            <form class="cx-settings-fields rq-form" @submit.prevent="submitDispute">
                <p>{{ selectedDispute.amount }} {{ selectedDispute.currency }}</p>
                <label class="cx-field"><span>{{ t('Action') }}</span>
                    <select v-model="action" :disabled="acting || actionBlocked" @change="confirmed = false; explanation = ''">
                        <option value="accept">{{ t('Accept dispute') }}</option>
                        <option value="evidence">{{ t('Submit text evidence') }}</option>
                    </select>
                </label>
                <p v-if="action === 'accept'">{{ t('Accepting the dispute may concede the claim. This sandbox action cannot be undone here.') }}</p>
                <label v-else class="cx-field"><span>{{ t('Evidence explanation') }}</span>
                    <textarea v-model="explanation" rows="5" maxlength="2000" required :disabled="acting || actionBlocked" autocomplete="off" />
                </label>
                <label><input v-model="confirmed" type="checkbox" required :disabled="acting || actionBlocked" /> {{ t('I confirm this sandbox dispute action.') }}</label>
                <p v-if="actionError" class="cx-error" role="alert">{{ actionError }}</p>
                <div class="rq-actions">
                    <button class="cx-btn" type="button" :disabled="acting" @click="closeDispute">{{ t('Cancel') }}</button>
                    <button class="cx-btn is-primary" :disabled="acting || actionBlocked || !confirmed || (action === 'evidence' && !explanation.trim())">{{ t('Confirm action') }}</button>
                </div>
            </form>
        </Panel>
        <Panel :title="t('Recent checks')">
            <div class="cx-table-wrap"><table class="cx-table">
                <thead><tr><th>{{ t('Scope') }}</th><th>{{ t('Checked') }}</th><th>{{ t('Differences') }}</th><th>{{ t('Errors') }}</th><th>{{ t('Finished') }}</th></tr></thead>
                <tbody><tr v-for="run in runs" :key="run.id"><td>{{ run.scope === 'pending' ? t('Waiting payments') : run.scope === 'subscription' ? t('Subscriptions') : run.scope === 'consistency' ? t('Receipts and promotions') : run.scope === 'disputes' ? t('Payment disputes') : t('Paid, last 35 days') }}</td><td>{{ run.counts?.checked ?? 0 }}</td><td>{{ run.counts?.mismatch ?? 0 }}</td><td>{{ run.counts?.errors ?? 0 }}</td><td class="cx-hint">{{ date(run.finishedAt) }}</td></tr></tbody>
            </table></div>
        </Panel>
        <ReauthDialog :open="actionReauth" url="/admin/reauthenticate" :two-factor="usesTwoFactor" @confirmed="actionReauth = false" @close="actionReauth = false" />
        <ReauthDialog :open="asking" url="/admin/reauthenticate" :two-factor="usesTwoFactor" @confirmed="asking = false; submit()" @close="asking = false" />
    </AppShell>
</template>

<style scoped>
.rq-form { margin-top: 1rem; max-width: 36rem; }
.rq-actions { display: flex; justify-content: flex-end; gap: .5rem; }
</style>
