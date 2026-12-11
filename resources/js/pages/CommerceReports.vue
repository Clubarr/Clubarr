<script setup>
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, report: Object, ledger: Object, period: Object, canExport: Boolean, exponentsByCurrency: Object });
const range = reactive({ ...props.period });
const apply = () => router.get('/admin/commerce/reports', range, { preserveState: true, replace: true });
const money = (minor, currency) => (minor === null || minor === undefined ? '—' : (minor / 10 ** (props.exponentsByCurrency[currency] ?? 2)).toFixed(props.exponentsByCurrency[currency] ?? 2));
const exportUrl = currency => `/admin/commerce/reports/export?${new URLSearchParams({ currency, from: props.period.from, to: props.period.to })}`;
const revenue = [['gross', 'Gross'], ['provider_orders', 'One-time, payment provider'], ['manual_orders', 'One-time, manual payments'], ['subscription_periods', 'Subscription periods'],
    ['refunds', 'Refunds'], ['disputes', 'Disputes'], ['fees', 'Fees'], ['net', 'Net']];
</script>

<template>
    <AppShell title="Reports" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Reports')" :description="t('Totals per currency for the chosen period. Currencies are never added together.')" />
        <Panel :title="t('Period')">
            <form class="rp-range" @submit.prevent="apply">
                <label class="cx-field"><span>{{ t('From') }}</span><input v-model="range.from" type="date" required /></label>
                <label class="cx-field"><span>{{ t('To') }}</span><input v-model="range.to" type="date" required /></label>
                <button class="cx-btn is-primary">{{ t('Show') }}</button>
            </form>
        </Panel>
        <p v-if="!Object.keys(report.currencies).length" class="cx-hint" role="status">{{ t('No payments or subscriptions in this period.') }}</p>
        <Panel v-for="(r, currency) in report.currencies" :key="currency" :title="currency">
            <template v-if="canExport"><a class="cx-btn rp-export" :href="exportUrl(currency)">{{ t('Download CSV') }}</a></template>
            <div class="rp-grid">
                <section>
                    <h3>{{ t('Revenue') }}</h3>
                    <dl class="rp-dl">
                        <template v-for="[key, label] in revenue" :key="key">
                            <dt>{{ t(label) }}</dt><dd>{{ money(r[key], currency) }}</dd>
                        </template>
                    </dl>
                    <p class="cx-hint">{{ t('Complete provider totals, fees and net are not verified yet.') }}</p>
                </section>
                <section>
                    <h3>{{ t('Subscriptions') }}</h3>
                    <dl class="rp-dl">
                        <dt>{{ t('Monthly recurring revenue') }}</dt><dd>{{ money(r.mrr, currency) }}</dd>
                        <dt>{{ t('Active now') }}</dt><dd>{{ r.active_subscriptions }}</dd>
                        <dt>{{ t('New in period') }}</dt><dd>{{ r.new_subscriptions }}</dd>
                        <dt>{{ t('Ended in period') }}</dt><dd>{{ r.churned_subscriptions }}</dd>
                        <dt>{{ t('Payments in period') }}</dt><dd>{{ r.payments }}</dd>
                    </dl>
                    <template v-if="Object.keys(r.churn_reasons).length">
                        <h4>{{ t('Cancellation reasons') }}</h4>
                        <ul class="rp-list"><li v-for="(n, reason) in r.churn_reasons" :key="reason">{{ reason }}: {{ n }}</li></ul>
                    </template>
                </section>
                <section v-if="r.promotions.length">
                    <h3>{{ t('Promotions') }}</h3>
                    <ul class="rp-list"><li v-for="p in r.promotions" :key="p.name">{{ p.name }}: {{ t(':n uses, :discount discount, :revenue revenue', { n: p.uses, discount: money(p.discount, currency), revenue: money(p.revenue, currency) }) }}</li></ul>
                </section>
            </div>
        </Panel>
        <Panel :title="t('Recorded sandbox ledger')">
            <p class="cx-hint">{{ t('Incomplete test data only. Do not add these amounts to the order totals above. Dates reflect local recording and confirmation; pending refunds are counted across all dates.') }}</p>
            <p v-if="!Object.keys(ledger?.currencies ?? {}).length" class="cx-hint">{{ t('No recorded sandbox payments or refunds.') }}</p>
            <section v-for="(r, currency) in ledger?.currencies ?? {}" :key="currency">
                <h3>{{ currency }}</h3>
                <a v-if="canExport && !report.currencies[currency]" class="cx-btn" :href="exportUrl(currency)">{{ t('Download CSV') }}</a>
                <dl class="rp-dl">
                    <dt>{{ t('Recorded captures') }}</dt><dd>{{ money(r.captured, currency) }}</dd>
                    <dt>{{ t('Confirmed refunds') }}</dt><dd>{{ money(r.refunds, currency) }}</dd>
                    <dt>{{ t('Payments') }}</dt><dd>{{ r.payments }}</dd>
                    <dt>{{ t('Unresolved refunds') }}</dt><dd>{{ r.pending_refunds }}</dd>
                    <dt>{{ t('Fees') }}</dt><dd>{{ money(r.fees, currency) }}</dd>
                    <dt>{{ t('Net') }}</dt><dd>—</dd>
                </dl>
                <div class="rp-grid rp-gateways">
                    <section v-for="(facts, gateway) in ledger?.gateways?.[currency] ?? {}" :key="gateway">
                        <h4>{{ ({fake: 'FakeGateway', stripe: 'Stripe', paypal: 'PayPal'})[gateway] ?? gateway }}</h4>
                        <dl class="rp-dl">
                            <dt>{{ t('Recorded captures') }}</dt><dd>{{ money(facts.captured, currency) }}</dd>
                            <dt>{{ t('Payments') }}</dt><dd>{{ facts.payments }}</dd>
                            <dt>{{ t('Fees') }}</dt><dd>{{ money(facts.fees, currency) }}</dd>
                        </dl>
                    </section>
                </div>
            </section>
        </Panel>
    </AppShell>
</template>

<style scoped>
.rp-range { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; }
.rp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 1.5rem; }
.rp-grid h3 { font-size: .95rem; margin: 0 0 .5rem; }
.rp-grid h4 { font-size: .85rem; margin: .9rem 0 .3rem; }
.rp-dl { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .35rem 1rem; margin: 0 0 .5rem; }
.rp-dl dd { margin: 0; font-variant-numeric: tabular-nums; text-align: right; }
.rp-list { margin: 0; padding-left: 1.1rem; display: grid; gap: .25rem; }
.rp-export { float: right; }
.rp-gateways { margin-block: 1rem; }
.rp-gateways > section { min-width: 0; border: 1px solid var(--cx-line); border-radius: .6rem; padding: .85rem; }
.rp-dl dt, .rp-dl dd { overflow-wrap: anywhere; }
</style>
