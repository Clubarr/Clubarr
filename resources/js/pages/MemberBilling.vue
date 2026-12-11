<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Receipt } from 'lucide-vue-next';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import BillingProfileForm from '../components/member/BillingProfileForm.vue';
import MxSection from '../components/member/MxSection.vue';
import { t } from '../support/i18n.js';
import { every, statusLabel } from '../support/subscriptions.js';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, orders: Array, profile: Object, countries: Array,
    paymentHistory: { type: Object, default: () => ({ payments: [], refunds: [] }) },
    subscriptions: { type: Array, default: () => [] }, documents: { type: Array, default: () => [] }, cancelReasons: { type: Array, default: () => [] } });
const page = usePage().props;
const date = iso => (iso ? new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : '');
const statusTone = s => ({ active: 'ok', trialing: 'ok', past_due: 'warn', suspended: 'fail' }[s] ?? 'none');
const cancelling = ref(null);
const cancelForm = useForm({ reason: '', comment: '' });
function openCancel(s) { cancelling.value = s; cancelForm.reset(); cancelForm.clearErrors(); }
const changing = ref(null);
const changeForm = useForm({ price: '' });
function openChange(s) { changing.value = s; changeForm.reset(); changeForm.clearErrors(); }
function confirmChange() {
    changeForm.post(`/my-billing/subscriptions/${changing.value.id}/change`, { preserveScroll: true, onSuccess: () => { changing.value = null; } });
}
function cancelChange(s) { changeForm.post(`/my-billing/subscriptions/${s.id}/change/cancel`, { preserveScroll: true }); }
function confirmCancel() {
    cancelForm.post(`/my-billing/subscriptions/${cancelling.value.id}/cancel`, { preserveScroll: true, onSuccess: () => { cancelling.value = null; } });
}
</script>

<template>
    <AppShell :title="t('Billing')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text"><h1>{{ t('Billing') }}</h1><p>{{ t('Your orders and their payment and delivery status.') }}</p></div>
            <div v-if="urls.store" class="mx-head-actions"><Link class="mx-btn" :href="urls.store">{{ t('Store') }}</Link></div>
        </header>
        <MxNotice v-if="page.flash?.notice" tone="ok" :title="page.flash.notice" role="status" />
        <MxSection v-if="subscriptions.length" :title="t('Plans')">
            <ul class="bill-list">
                <li v-for="s in subscriptions" :key="s.id" class="mx-card plan-card">
                    <div class="plan-head">
                        <strong>{{ s.plan }}</strong>
                        <span class="bill-status" :class="`is-${statusTone(s.status)}`">{{ statusLabel(s.status) }}</span>
                    </div>
                    <p class="plan-price"><span class="bill-amount">{{ s.amount }} {{ s.currency }}</span> <span class="mx-hint">{{ every(s) }}</span></p>
                    <p v-if="s.status === 'trialing' && s.trialEndsAt" class="mx-hint">{{ t('Free trial until :date.', { date: date(s.trialEndsAt) }) }}</p>
                    <p v-if="s.renewsAt">{{ t('Renews on :date.', { date: date(s.renewsAt) }) }}
                        <span v-if="s.reminderDays" class="mx-hint">{{ t('We remind you :days days before.', { days: s.reminderDays }) }}</span></p>
                    <p v-if="s.endsAt">{{ t('Cancelled. You keep access until :date.', { date: date(s.endsAt) }) }}</p>
                    <p v-if="s.status === 'past_due'" class="mx-hint">{{ t('The last payment failed. Your access continues for now; update your payment method with the payment provider.') }}</p>
                    <p v-if="s.scheduledPlan" class="mx-hint">{{ t('Changes to :plan at the next renewal.', { plan: s.scheduledPlan }) }}</p>
                    <div v-if="s.canCancel || s.changeOptions?.length || s.canCancelChange" class="plan-actions">
                        <button v-if="s.changeOptions?.length" type="button" class="mx-btn mx-btn-small" @click="openChange(s)">{{ t('Change plan') }}</button>
                        <button v-if="s.canCancelChange" type="button" class="mx-btn mx-btn-small" :disabled="changeForm.processing" @click="cancelChange(s)">{{ t('Keep my current plan') }}</button>
                        <button v-if="s.canManagePayment" type="button" class="mx-btn mx-btn-small" @click="router.post(`/my-billing/subscriptions/${s.id}/portal`)">{{ t('Manage payment method') }}</button>
                        <button v-if="s.canCancel" type="button" class="mx-btn mx-btn-small" @click="openCancel(s)">{{ t('Cancel plan') }}</button>
                    </div>
                </li>
            </ul>
            <p v-if="page.errors?.subscription" class="mx-error" role="alert">{{ page.errors.subscription }}</p>
        </MxSection>
        <MxDialog :open="cancelling !== null" :title="t('Cancel :plan?', { plan: cancelling?.plan ?? '' })" @close="cancelling = null">
            <form v-if="cancelling" id="plan-cancel" class="mx-form" @submit.prevent="confirmCancel">
                <p>{{ t('Your plan stops renewing. You keep access until :date, and you are not charged again.', { date: date(cancelling.renewsAt) }) }}</p>
                <label class="mx-field"><span>{{ t('Why are you cancelling? (optional)') }}</span>
                    <select v-model="cancelForm.reason" :aria-invalid="cancelForm.errors.reason ? 'true' : undefined">
                        <option value="">{{ t('Prefer not to say') }}</option>
                        <option v-for="r in cancelReasons" :key="r.value" :value="r.value">{{ r.label }}</option>
                    </select></label>
                <label class="mx-field"><span>{{ t('Anything else? (optional)') }}</span>
                    <textarea v-model.trim="cancelForm.comment" rows="3" maxlength="1000" :aria-invalid="cancelForm.errors.comment ? 'true' : undefined"></textarea></label>
                <p v-for="e in [cancelForm.errors.reason, cancelForm.errors.comment, cancelForm.errors.subscription].filter(Boolean)" :key="e" class="mx-error" role="alert">{{ e }}</p>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="cancelling = null">{{ t('Keep my plan') }}</button>
                <button class="mx-btn mx-btn-danger" type="submit" form="plan-cancel" :disabled="cancelForm.processing">{{ t('Cancel plan') }}</button>
            </template>
        </MxDialog>
        <MxDialog :open="changing !== null" :title="t('Change plan')" @close="changing = null">
            <form v-if="changing" id="plan-change" class="mx-form" @submit.prevent="confirmChange">
                <p>{{ t('The new plan starts at your next renewal on :date. You keep your current plan until then, and nothing is charged now.', { date: date(changing.renewsAt) }) }}</p>
                <fieldset class="plan-options"><legend class="mx-hint">{{ t('Choose a plan') }}</legend>
                    <label v-for="o in changing.changeOptions" :key="o.id" class="mx-card plan-option">
                        <input v-model="changeForm.price" type="radio" name="price" :value="o.id" required />
                        <span><strong>{{ o.plan }}</strong> <span class="mx-hint">{{ o.amount }} {{ o.currency }} {{ every(o) }}</span></span>
                    </label>
                </fieldset>
                <p v-for="e in [changeForm.errors.price, changeForm.errors.subscription].filter(Boolean)" :key="e" class="mx-error" role="alert">{{ e }}</p>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="changing = null">{{ t('Cancel') }}</button>
                <button class="mx-btn mx-btn-primary" type="submit" form="plan-change" :disabled="changeForm.processing || !changeForm.price">{{ t('Change at renewal') }}</button>
            </template>
        </MxDialog>
        <MxSection :title="t('Orders')">
            <MxEmpty v-if="!orders.length" :icon="Receipt" :title="t('No orders yet.')" :body="urls.store ? t('Purchases from the store appear here.') : t('Purchases appear here when the store is open.')" />
            <ul v-else class="bill-list">
                <li v-for="o in orders" :key="o.id" class="mx-card bill-row">
                    <div class="bill-main">
                        <strong>{{ o.product }}</strong>
                        <span class="mx-hint">{{ date(o.createdAt) }} · {{ t('Order') }} <code>{{ o.id.slice(-8) }}</code></span>
                    </div>
                    <span class="bill-amount">{{ o.total }} {{ o.currency }}</span>
                    <span class="bill-status" :class="`is-${o.status.tone}`">{{ o.status.label }}</span>
                    <Link class="mx-btn mx-btn-small" :href="o.url" :aria-label="`${t('Details')}: ${o.product}`">{{ t('Details') }}</Link>
                </li>
            </ul>
        </MxSection>
        <MxSection :title="t('Payment history')" :intro="t('Recorded payments and confirmed refunds only. Provider history may be incomplete. The latest 100 of each are shown; download billing data for all recorded entries.')">
            <p v-if="!paymentHistory.payments.length && !paymentHistory.refunds.length" class="mx-hint">{{ t('No recorded payments or refunds.') }}</p>
            <ul v-else class="bill-list">
                <li v-for="(p, index) in paymentHistory.payments" :key="'payment-'+index" class="mx-card bill-row">
                    <div class="bill-main">
                        <strong>{{ t('Recorded payment') }} · {{ ({fake: 'FakeGateway', stripe: 'Stripe', paypal: 'PayPal'})[p.gateway] ?? p.gateway }} · {{ p.environment === 'sandbox' ? t('Test mode') : t('Payment') }}</strong>
                        <span class="mx-hint">{{ date(p.recordedAt) }} · {{ t('Order') }} <code>{{ p.order.slice(-8) }}</code></span>
                        <span v-if="p.periodStart && p.periodEnd" class="mx-hint">{{ date(p.periodStart) }} – {{ date(p.periodEnd) }}</span>
                        <span class="mx-hint">{{ t('Confirmed refunds') }}: {{ p.refunded }} {{ p.currency }}</span>
                    </div>
                    <span class="bill-amount">{{ p.amount }} {{ p.currency }}</span>
                </li>
                <li v-for="(r, index) in paymentHistory.refunds" :key="'refund-'+index" class="mx-card bill-row">
                    <div class="bill-main"><strong>{{ t('Confirmed refund') }} · {{ ({fake: 'FakeGateway', stripe: 'Stripe', paypal: 'PayPal'})[r.gateway] ?? r.gateway }} · {{ r.environment === 'sandbox' ? t('Test mode') : t('Payment') }}</strong>
                        <span class="mx-hint">{{ date(r.confirmedAt) }} · {{ t('Order') }} <code>{{ r.order.slice(-8) }}</code></span></div>
                    <span class="bill-amount">{{ r.amount }} {{ r.currency }}</span>
                </li>
            </ul>
        </MxSection>
        <MxSection v-if="documents.length" :title="t('Receipts')" :intro="t('Open a receipt to view or print it. Use your browser to save it as a PDF.')">
            <ul class="bill-list">
                <li v-for="d in documents" :key="d.id" class="mx-card bill-row">
                    <div class="bill-main"><strong>{{ d.number }}</strong><span class="mx-hint">{{ date(d.issuedAt) }}</span>
                        <a v-for="n in d.creditNotes ?? []" :key="n.id" class="mx-hint" :href="n.url" target="_blank" rel="noopener">{{ t('Credit note :number (:total :currency)', { number: n.number, total: n.total, currency: d.currency }) }}</a></div>
                    <span class="bill-amount">{{ d.total }} {{ d.currency }}</span>
                    <span></span>
                    <span class="doc-actions"><a class="mx-btn mx-btn-small" :href="d.url" target="_blank" rel="noopener" :aria-label="`${t('Open receipt')} ${d.number}`">{{ t('Open') }}</a>
                        <a class="mx-btn mx-btn-small" :href="d.pdf" :aria-label="`${t('Download PDF')} ${d.number}`">PDF</a></span>
                </li>
            </ul>
        </MxSection>
        <MxSection :title="t('Billing details')" :intro="t('Used on receipts and to work out tax. Only staff with permission can see them.')">
            <p class="bill-export"><a class="mx-btn mx-btn-small" href="/my-billing/export">{{ t('Download my billing data') }}</a></p>
            <BillingProfileForm :profile="profile" :countries="countries" />
        </MxSection>
    </AppShell>
</template>

<style scoped>
.bill-list { display: grid; gap: .6rem; margin: 0; padding: 0; list-style: none; }
.bill-row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto auto; align-items: center; gap: .5rem 1rem; padding: .8rem 1rem; }
.bill-export { margin: 0 0 1rem; }
.doc-actions { display: inline-flex; gap: .4rem; }
.plan-card { display: grid; gap: .35rem; padding: .9rem 1rem; }
.plan-card p { margin: 0; }
.plan-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; }
.plan-price .bill-amount { font-size: 1.15rem; font-weight: 600; }
.plan-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .5rem; margin-top: .25rem; }
.plan-options { display: grid; gap: .5rem; margin: 0; padding: 0; border: 0; }
.plan-option { display: flex; align-items: center; gap: .6rem; padding: .6rem .8rem; cursor: pointer; }
.bill-main { display: grid; min-width: 0; gap: .15rem; }
.bill-main strong { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bill-amount { font-variant-numeric: tabular-nums; white-space: nowrap; }
.bill-status { padding: .15rem .55rem; border: 1px solid var(--mx-line); border-radius: 999px; font-size: .8rem; white-space: nowrap; }
.bill-status.is-ok { border-color: var(--mx-ok); background: var(--mx-ok-soft); }
.bill-status.is-fail { border-color: var(--mx-fail); background: var(--mx-fail-soft); }
.bill-status.is-warn { border-color: var(--mx-warn); background: var(--mx-warn-soft); }
@media (max-width: 40rem) {
    .bill-row { grid-template-columns: minmax(0, 1fr) auto; }
    .bill-status { justify-self: start; }
}
</style>
