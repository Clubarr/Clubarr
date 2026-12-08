<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { filterDeliveries } from '../support/notificationCenter.js';
import { BellRing, CircleCheck, Settings2, Siren, Workflow } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Kpi from '../components/analytics/Kpi.vue';
import { SEVERITY_LABEL, SEVERITY_TONE } from '../support/analytics.js';
import { dateTime, number, relative } from '../support/format.js';
import { mark, t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, filters: Object, counts: Object, alerts: Object, rules: Array, minSeverity: String, channels: Array, delivery: Object });
const STATUSES = { open: mark('Open'), acknowledged: mark('Acknowledged'), resolved: mark('Resolved') };
const COUNT_LABELS = { critical: mark('Critical'), warning: mark('Warnings'), info: mark('Information') };
const CHANNELS = { discord: 'Discord', ntfy: 'ntfy', telegram: 'Telegram', gotify: 'Gotify', webhook: 'Webhook' };

const deliveryChannel = ref('');
const deliveryStatus = ref('');
const deliveryLabels = { attempting: mark('Attempting'), accepted: mark('Accepted by provider'), retrying: mark('Retry pending'), failed: mark('Failed'), skipped: mark('Skipped') };
const deliveryTones = { attempting: 'info', accepted: 'ok', retrying: 'warn', failed: 'fail', skipped: 'off' };
const recentDeliveries = computed(() => filterDeliveries(props.delivery?.recent ?? [], deliveryChannel.value, deliveryStatus.value));
function filter(extra) {
    router.get(props.urls.alertCenter, { status: props.filters.status || undefined, severity: props.filters.severity || undefined, ...extra }, { preserveState: true, preserveScroll: true });
}
const acknowledge = a => router.post(a.acknowledge, {}, { preserveScroll: true });

const form = useForm({
    rules: Object.fromEntries(props.rules.map(r => [r.key, { enabled: r.enabled, threshold: r.threshold, severity: r.severity, cooldown: r.cooldown }])),
    minSeverity: props.minSeverity || 'info',
});
const save = () => form.post(props.urls.rules, { preserveScroll: true });
</script>

<template>
    <AppShell :title="t('Alert center')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Notification Center')" :description="t('Problems Clubarr found by itself. An alert closes when the problem is gone.')" />
            <AnalyticsNav :urls="urls" :current="current" />
            <Notice />

            <Panel v-if="delivery" :title="t('Delivery overview')" :description="t('Observed admin-channel jobs in the last seven days. Acceptance is not a read receipt.')" :icon="BellRing">
                <div class="nc-grid">
                    <div v-for="(label, state) in deliveryLabels" :key="state" class="nc-tile">
                        <span class="cx-hint">{{ t(label) }}</span>
                        <strong>{{ number(delivery.counts[state] ?? 0) }}</strong>
                    </div>
                </div>
                <p class="cx-hint">{{ t('Jobs not yet attempted are not counted. Earlier history is unavailable.') }}</p>
                <div class="nc-grid">
                    <article v-for="channel in delivery.channels" :key="channel.key" class="nc-tile">
                        <strong>{{ channel.label }}</strong>
                        <StatusBadge :status="channel.configured ? 'info' : 'off'" :label="channel.configured ? t('Configured') : t('Not configured')" />
                        <small class="cx-hint">{{ channel.lastAt ? t('Last recorded attempt: :time', { time: dateTime(channel.lastAt) }) : t('No recorded attempt') }}</small>
                    </article>
                    <article v-if="delivery.mail" class="nc-tile">
                        <strong>{{ t('Email') }}</strong>
                        <StatusBadge :status="delivery.mail.configured ? 'info' : 'off'" :label="delivery.mail.configured ? t('Configured') : t('Not configured')" />
                        <span>{{ delivery.mail.logged === null ? t('Mail log disabled') : t(':count recorded mails in seven days', { count: delivery.mail.logged }) }}</span>
                        <span v-if="delivery.mail.failure" class="cx-hint">{{ t('A mail failure was recorded') }}</span>
                        <Link v-if="urls.notificationMail" class="cx-btn" :href="urls.notificationMail">{{ t('Mail log') }}</Link>
                    </article>
                </div>
            </Panel>
            <Panel v-if="delivery" :title="t('Recent delivery history')" :description="t('Latest 30 recorded jobs within 30 days, without message text or destinations.')">
                <div class="nc-filters">
                    <select v-model="deliveryChannel" :aria-label="t('Channel')">
                        <option value="">{{ t('All channels') }}</option>
                        <option v-for="channel in delivery.channels" :key="channel.key" :value="channel.key">{{ channel.label }}</option>
                    </select>
                    <select v-model="deliveryStatus" :aria-label="t('Status')">
                        <option value="">{{ t('All statuses') }}</option>
                        <option v-for="(label,state) in deliveryLabels" :key="state" :value="state">{{ t(label) }}</option>
                    </select>
                </div>
                <ul v-if="recentDeliveries.length" class="cx-list">
                    <li v-for="entry in recentDeliveries" :key="entry.id" class="nc-entry">
                        <div class="cx-list-main"><strong>{{ CHANNELS[entry.channel] ?? entry.channel }}</strong><small>{{ dateTime(entry.at) }} · {{ t('Attempt :count', { count: entry.attempts }) }}</small></div>
                        <StatusBadge :status="deliveryTones[entry.status] ?? 'off'" :label="t(deliveryLabels[entry.status] ?? entry.status)" />
                    </li>
                </ul>
                <EmptyState v-else :title="t('No matching deliveries')" />
            </Panel>

            <div class="cx-stats">
                <Kpi v-for="s in ['critical', 'warning', 'info']" :key="s" :label="t(COUNT_LABELS[s])" :value="number(counts[s] ?? 0)" :icon="Siren"
                    :tone="counts[s] && s !== 'info' ? SEVERITY_TONE[s] : undefined" :detail="t('Open or acknowledged')" />
            </div>

            <Panel :title="t('Alerts')" :icon="Siren" flush>
                <template #actions>
                    <form class="cx-filters" role="search" @submit.prevent>
                        <select :value="filters.status ?? ''" :aria-label="t('Status')" @change="filter({ status: $event.target.value || undefined })">
                            <option value="">{{ t('Open first, then closed') }}</option>
                            <option v-for="(label, key) in STATUSES" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                        <select :value="filters.severity ?? ''" :aria-label="t('Severity')" @change="filter({ severity: $event.target.value || undefined })">
                            <option value="">{{ t('All severities') }}</option>
                            <option v-for="s in ['critical', 'warning', 'info']" :key="s" :value="s">{{ t(SEVERITY_LABEL[s]) }}</option>
                        </select>
                    </form>
                </template>
                <ul v-if="alerts.data.length" class="cx-list">
                    <li v-for="a in alerts.data" :key="a.id" style="align-items: flex-start; flex-wrap: wrap">
                        <div class="cx-list-main">
                            <span class="ca-badges">
                                <StatusBadge :status="SEVERITY_TONE[a.severity] ?? 'off'" :label="t(SEVERITY_LABEL[a.severity] ?? a.severity)" />
                                <StatusBadge :status="a.status === 'open' ? 'warn' : a.status === 'resolved' ? 'ok' : 'info'" :label="t(STATUSES[a.status] ?? a.status)" />
                            </span>
                            <strong>{{ a.title }}</strong>
                            <span v-if="a.detail">{{ a.detail }}</span>
                            <small>{{ t(a.ruleLabel) }} · {{ tc('{1} :count time|[2,*] :count times', a.count) }}</small>
                            <small>
                                {{ t('Opened :time', { time: relative(a.openedAt) }) }} · {{ t('Last seen :time', { time: relative(a.lastSeenAt) }) }}
                                <template v-if="a.resolvedAt"> · {{ t('Resolved :time', { time: relative(a.resolvedAt) }) }}</template>
                                <template v-if="a.acknowledgedAt"> · {{ a.acknowledgedBy ? t('Acknowledged by :name :time', { name: a.acknowledgedBy, time: relative(a.acknowledgedAt) }) : t('Acknowledged :time', { time: relative(a.acknowledgedAt) }) }}</template>
                            </small>
                            <small class="sr-only">{{ dateTime(a.openedAt) }}</small>
                        </div>
                        <button v-if="a.acknowledge" type="button" class="cx-btn ca-tall" @click="acknowledge(a)"><CircleCheck :size="15" aria-hidden="true" /> {{ t('Acknowledge') }}<span class="sr-only"> {{ a.title }}</span></button>
                    </li>
                </ul>
                <EmptyState v-else :icon="CircleCheck" :title="t('No alerts')" :text="t('Nothing needs your attention.')" />
                <template v-if="alerts.last_page > 1" #footer>
                    <nav class="cx-actions" :aria-label="t('Alert pages')">
                        <Link v-if="alerts.prev_page_url" class="cx-btn ca-tall" :href="alerts.prev_page_url" preserve-scroll>{{ t('Previous') }}</Link>
                        <span>{{ t('Page :page of :last', { page: alerts.current_page, last: alerts.last_page }) }}</span>
                        <Link v-if="alerts.next_page_url" class="cx-btn ca-tall" :href="alerts.next_page_url" preserve-scroll>{{ t('Next') }}</Link>
                    </nav>
                </template>
            </Panel>

            <div class="cx-grid cx-grid-2">
                <Panel :title="t('Where alerts go')" :icon="BellRing">
                    <p v-if="channels.length">{{ t('Alerts are sent to:') }}</p>
                    <ul v-if="channels.length" class="cx-chips" :aria-label="t('Configured channels')"><li v-for="c in channels" :key="c" class="cx-chip">{{ CHANNELS[c] ?? c }}</li></ul>
                    <p v-else>{{ t('No alert channel is set up yet. Alerts are only shown here.') }}</p>
                    <p class="cx-hint">{{ t('For more control, build a workflow triggered by "The alert center opened an alert": it can mail, post, or open a ticket depending on the rule or severity.') }}</p>
                    <div class="cx-actions" style="margin-top: .75rem">
                        <Link v-if="urls.alertSettings" class="cx-btn ca-tall" :href="urls.alertSettings"><Settings2 :size="15" aria-hidden="true" /> {{ t('Alert settings') }}</Link>
                        <Link v-if="urls.workflows" class="cx-btn ca-tall" :href="urls.workflows"><Workflow :size="15" aria-hidden="true" /> {{ t('Workflows') }}</Link>
                    </div>
                </Panel>
            </div>

            <Panel v-if="urls.rules" :title="t('Rules')" :description="t('When an alert opens, and how serious it is.')" :icon="Settings2" flush>
                <form @submit.prevent="save">
                    <ul class="ca-rules">
                        <li v-for="r in rules" :key="r.key" class="ca-rule">
                            <strong>{{ t(r.label) }}</strong>
                            <label class="cx-check"><input v-model="form.rules[r.key].enabled" type="checkbox"> {{ t('Enabled') }}</label>
                            <label class="cx-field">{{ t('Threshold (:unit)', { unit: t(r.unit) }) }}<input v-model.number="form.rules[r.key].threshold" type="number" min="1" max="100000" required inputmode="numeric"></label>
                            <label class="cx-field">{{ t('Severity') }}
                                <select v-model="form.rules[r.key].severity"><option v-for="s in ['info', 'warning', 'critical']" :key="s" :value="s">{{ t(SEVERITY_LABEL[s]) }}</option></select>
                            </label>
                            <label class="cx-field">{{ t('Cooldown (minutes)') }}<input v-model.number="form.rules[r.key].cooldown" type="number" min="0" max="1440" required inputmode="numeric"></label>
                            <small v-for="(msg, key) in form.errors" v-show="key.startsWith(`rules.${r.key}.`)" :key="key" class="cx-error" role="alert">{{ msg }}</small>
                        </li>
                    </ul>
                    <div style="padding: 0 1rem 1rem; display: grid; gap: .75rem">
                        <label class="cx-field" style="max-width: 20rem">{{ t('Send notifications from this severity') }}
                            <select v-model="form.minSeverity" style="min-height: 2.75rem"><option v-for="s in ['info', 'warning', 'critical']" :key="s" :value="s">{{ t(SEVERITY_LABEL[s]) }}</option></select>
                            <small v-if="form.errors.minSeverity" class="cx-error" role="alert">{{ form.errors.minSeverity }}</small>
                        </label>
                        <div><button class="cx-btn is-primary ca-tall" :disabled="form.processing">{{ t('Save rules') }}</button></div>
                    </div>
                </form>
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped>
.nc-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr)); gap:.65rem; }
.nc-tile { display:grid; gap:.4rem; justify-items:start; padding:.75rem; background:var(--cx-surface-2); border:1px solid var(--cx-line); border-radius:var(--cx-radius); overflow-wrap:anywhere; min-width:0; }
.nc-tile strong { font-size:1.15rem; }
.nc-filters { display:flex; flex-wrap:wrap; gap:.5rem; margin-bottom:.75rem; }
.nc-filters select, .nc-tile .cx-btn { min-height:44px; max-width:100%; }
.nc-entry { flex-wrap:wrap; gap:.5rem; }
</style>
