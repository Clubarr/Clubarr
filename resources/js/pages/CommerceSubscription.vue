<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';
import { statusLabel, every } from '../support/subscriptions.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, subscription: Object, canManage: Boolean,
    reauthUrl: String, usesTwoFactor: Boolean, history: Array, reviewItems: Array, reviewUrl: String,
});
const page = usePage();
const s = props.subscription;
const base = `/admin/commerce/subscriptions/${s.id}`;
const form = useForm({ when: props.subscription.cancelAtPeriodEnd ? 'now' : 'period_end', note: '' });
const asking = ref(null); // 'cancel' | 'reveal' | 'change'
const pendingChange = ref(null);
const refreshing = ref(false);
const date = iso => (iso ? new Date(iso).toLocaleString() : '—');
function refresh() { refreshing.value = true; router.post(`${base}/refresh`, {}, { preserveScroll: true, onFinish: () => { refreshing.value = false; } }); }
function confirmed() {
    const what = asking.value;
    asking.value = null;
    if (what === 'cancel') form.post(`${base}/cancel`, { preserveScroll: true, onSuccess: () => form.reset() });
    if (what === 'change') router.post(`${base}/changes/${pendingChange.value}/cancel`, {}, { preserveScroll: true });
    if (what === 'reveal') router.get(base, { reveal: 1 }, { preserveScroll: true, preserveState: true, only: ['subscription'] });
}
const open = ['active', 'trialing', 'past_due', 'suspended'].includes(s.status);
</script>

<template>
    <AppShell title="Subscription" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="subscription.plan" :description="subscription.id">
            <Link class="cx-btn" href="/admin/commerce/subscriptions">{{ t('All subscriptions') }}</Link>
        </PageHeader>
        <Notice />
        <p v-if="page.props.errors?.subscription" class="cx-error" role="alert">{{ page.props.errors.subscription }}</p>
        <Panel :title="t('Details')">
            <dl class="sx-dl">
                <dt>{{ t('Member') }}</dt><dd>{{ subscription.member }}</dd>
                <dt>{{ t('Status') }}</dt><dd><span class="cx-badge">{{ statusLabel(subscription.status) }}</span> <span v-if="subscription.cancelAtPeriodEnd" class="cx-hint">{{ t('Ends at period end') }}</span></dd>
                <dt>{{ t('Amount') }}</dt><dd>{{ subscription.amount }} {{ subscription.currency }} {{ every(subscription) }}</dd>
                <dt>{{ t('Current period') }}</dt><dd>{{ date(subscription.periodStart) }} – {{ date(subscription.periodEnd) }}</dd>
                <dt>{{ t('Gateway') }}</dt><dd>{{ subscription.gateway }} <span class="cx-hint">({{ subscription.gatewayEnvironment }})</span></dd>
                <dt>{{ t('Provider reference') }}</dt><dd><code>{{ subscription.providerRef ?? '—' }}</code></dd>
                <dt>{{ t('Order') }}</dt><dd><code>{{ subscription.order ?? '—' }}</code></dd>
                <dt>{{ t('Plan change') }}</dt><dd>{{ subscription.scheduledChange ? t('Scheduled for the next renewal') : t('None') }}</dd>
                <dt>{{ t('Cancellation reason') }}</dt><dd>{{ subscription.cancelReason ?? '—' }}</dd>
                <template v-if="subscription.hasComment">
                    <dt>{{ t('Member comment') }}</dt>
                    <dd><span v-if="subscription.cancelComment">{{ subscription.cancelComment }}</span>
                        <button v-else type="button" class="cx-btn" @click="asking = 'reveal'">{{ t('Show comment (audited)') }}</button></dd>
                </template>
            </dl>
            <div v-if="canManage" class="cx-actions"><button type="button" class="cx-btn" :disabled="refreshing" @click="refresh">{{ t('Refresh from provider') }}</button></div>
        </Panel>
        <Panel v-if="subscription.changes?.length" :title="t('Plan changes')">
            <ul class="sx-list">
                <li v-for="c in subscription.changes" :key="c.id">
                    {{ c.plan }} · {{ c.amount }} {{ c.currency }} · {{ date(c.effectiveAt) }} · <span class="cx-badge">{{ c.status }}</span>
                    <span v-if="c.failure" class="cx-hint"> ({{ c.failure }})</span>
                    <button v-if="canManage && c.status === 'scheduled'" type="button" class="cx-btn" @click="pendingChange = c.id; asking = 'change'">{{ t('Cancel change') }}</button>
                </li>
            </ul>
        </Panel>
        <Panel v-if="canManage && open" :title="t('Cancel subscription')" :description="t('The payment provider confirms first; nothing changes here if it does not.')">
            <form class="sx-form" @submit.prevent="asking = 'cancel'">
                <fieldset class="sx-when"><legend>{{ t('When') }}</legend>
                    <label v-if="!subscription.cancelAtPeriodEnd"><input v-model="form.when" type="radio" value="period_end" /> {{ t('At the end of the paid period (the member keeps access until then)') }}</label>
                    <label><input v-model="form.when" type="radio" value="now" /> {{ t('Now (stops billing immediately; refunds are separate)') }}</label>
                </fieldset>
                <label class="cx-field"><span>{{ t('Internal note') }}</span><textarea v-model="form.note" rows="2" maxlength="500" /></label>
                <small v-for="e in [form.errors.when, form.errors.note].filter(Boolean)" :key="e" class="cx-error">{{ e }}</small>
                <div><button class="cx-btn is-danger" :disabled="form.processing">{{ t('Cancel subscription') }}</button></div>
            </form>
        </Panel>
        <Panel :title="t('Review queue')">
            <p v-if="!reviewItems.length" class="cx-hint">{{ t('No review cases for this order.') }}</p>
            <ul v-else class="sx-list"><li v-for="i in reviewItems" :key="i.id">{{ i.kind }} · {{ i.finding }} · <span class="cx-badge">{{ i.review }}</span></li></ul>
            <Link class="cx-btn" :href="reviewUrl">{{ t('Open the review queue') }}</Link>
        </Panel>
        <Panel :title="t('History')">
            <p v-if="!history.length" class="cx-hint">{{ t('No events yet.') }}</p>
            <ol v-else class="sx-list"><li v-for="(h, n) in history" :key="n"><code>{{ h.action }}</code> <span class="cx-hint">{{ date(h.at) }}{{ h.byStaff ? ' · ' + t('staff') : '' }}</span></li></ol>
        </Panel>
        <ReauthDialog :open="asking !== null" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="asking = null" />
    </AppShell>
</template>

<style scoped>
.sx-dl { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: .45rem 1.25rem; margin: 0; }
.sx-dl dt { color: var(--cx-muted, inherit); }
.sx-dl dd { margin: 0; overflow-wrap: anywhere; }
.sx-form { display: grid; gap: .75rem; max-width: 36rem; }
.sx-when { display: grid; gap: .4rem; border: 0; padding: 0; margin: 0; }
.sx-list { display: grid; gap: .35rem; margin: 0 0 .75rem; padding-left: 1.1rem; }
@media (max-width: 40rem) { .sx-dl { grid-template-columns: 1fr; } .sx-dl dd { margin-bottom: .4rem; } }
</style>
