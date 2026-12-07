<script setup>
import { Link, router } from '@inertiajs/vue3';
import { Check, CircleCheck, ShieldAlert, ShieldCheck, X } from 'lucide-vue-next';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import SecurityNav from '../components/admin/SecurityNav.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import Kpi from '../components/analytics/Kpi.vue';
import { dateTime, number, relative } from '../support/format.js';
import { mark, t, tc } from '../support/i18n.js';
import { ACTION_LABEL, ACTION_STATUS, EVENT_STATUS, EVENT_TYPE, SEVERITY, SIGNAL_NOTE } from '../support/security.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, filters: Object, kpis: Object, events: Object, awaiting: Array, risk: Array, widgets: Array });
const KPIS = [
    ['openEvents', mark('Open events')], ['violations7d', mark('Violations (7 days)')], ['sharingCases', mark('Sharing cases')], ['highRisk', mark('Members at high risk')],
    ['suspended', mark('Suspended by Clubarr')], ['disabledMembers', mark('Disabled members')], ['awaitingApproval', mark('Awaiting your decision')], ['newDevices7d', mark('New devices (7 days)')],
    ['failedSignIns24h', mark('Failed sign-ins (24 hours)')], ['activeStreams', mark('Streams now')], ['webSessions', mark('Signed-in browsers (2 hours)')],
];
const STATUS_FILTER = { active: mark('Open and acknowledged'), open: mark('Open'), acknowledged: mark('Acknowledged'), resolved: mark('Resolved'), dismissed: mark('Dismissed') };

const q = ref(props.filters.q ?? '');
function filter(extra) {
    const next = { status: props.filters.status, type: props.filters.type, severity: props.filters.severity, q: q.value || undefined, ...extra };
    router.get(props.urls.security, Object.fromEntries(Object.entries(next).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
}
const post = (url, data = {}) => router.post(url, data, { preserveScroll: true });
const widgetRows = data => Object.entries(data ?? {});
</script>

<template>
    <AppShell :title="t('Security')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('System')" :title="t('Security')" :description="t('Policy violations, possible account sharing, devices and sign-ins in one place.')" />
            <SecurityNav :urls="urls" active="events" />
            <Notice />
            <p class="cx-hint">{{ t(SIGNAL_NOTE) }}</p>

            <div class="cx-stats">
                <Kpi v-for="[key, label] in KPIS" :key="key" :label="t(label)" :value="number(kpis[key] ?? 0)" :icon="ShieldAlert" :tone="key === 'awaitingApproval' && kpis[key] ? 'warn' : undefined" />
            </div>

            <Panel v-if="awaiting.length" :title="t('Needs your decision')" :description="t('Held actions wait here. Nothing is suspended or revoked until you approve it.')" :icon="ShieldAlert" flush>
                <ul class="cx-list">
                    <li v-for="a in awaiting" :key="a.id" style="flex-wrap: wrap; align-items: flex-start">
                        <div class="cx-list-main">
                            <span class="cx-chips">
                                <StatusBadge status="warn" :label="t(ACTION_STATUS.awaiting[1])" />
                                <strong>{{ t(ACTION_LABEL[a.action] ?? a.action) }}</strong>
                            </span>
                            <Link v-if="a.member && a.memberUrl" :href="a.memberUrl">{{ a.member.name }}</Link><span v-else-if="a.member">{{ a.member.name }}</span>
                            <span v-if="a.reason">{{ a.reason }}</span>
                            <small>{{ relative(a.at) }}</small>
                        </div>
                        <div class="cx-actions">
                            <button v-if="a.approveUrl" type="button" class="cx-btn is-sm is-primary" @click="post(a.approveUrl)"><Check :size="14" aria-hidden="true" /> {{ t('Approve') }}<span class="sr-only"> {{ t(ACTION_LABEL[a.action] ?? a.action) }} {{ a.member?.name }}</span></button>
                            <button type="button" class="cx-btn is-sm" @click="post(a.declineUrl)"><X :size="14" aria-hidden="true" /> {{ t('Decline') }}<span class="sr-only"> {{ t(ACTION_LABEL[a.action] ?? a.action) }} {{ a.member?.name }}</span></button>
                        </div>
                    </li>
                </ul>
            </Panel>

            <Panel :title="t('Highest risk')" :description="t('A score is a suspicion, not a verdict. Open the member to see the reasons.')" :icon="ShieldCheck" flush>
                <ol v-if="risk.length" class="cx-list">
                    <li v-for="r in risk" :key="r.member.id">
                        <div class="cx-list-main">
                            <Link :href="r.url"><strong>{{ r.member.name }}</strong></Link>
                            <small>{{ tc('{1} :count signal|[2,*] :count signals', r.signals) }}</small>
                        </div>
                        <StatusBadge :status="r.score >= 85 ? 'fail' : r.score >= 60 ? 'warn' : 'info'" :label="t('Risk :score of 100', { score: r.score })" />
                    </li>
                </ol>
                <EmptyState v-else :icon="ShieldCheck" :title="t('No risk scores yet')" :text="t('Scores are worked out every hour from the last 30 days of playback.')" />
            </Panel>

            <Panel :title="t('Events')" :icon="ShieldAlert" flush>
                    <form class="cx-filters" role="search" style="padding: .8rem 1rem; border-bottom: 1px solid var(--cx-line)" @submit.prevent="filter()">
                        <input v-model="q" type="search" :aria-label="t('Search events or members')" :placeholder="t('Search')" maxlength="100">
                        <select :value="filters.status" :aria-label="t('Status')" @change="filter({ status: $event.target.value })">
                            <option v-for="(label, key) in STATUS_FILTER" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                        <select :value="filters.type ?? ''" :aria-label="t('Type')" @change="filter({ type: $event.target.value || undefined })">
                            <option value="">{{ t('All types') }}</option>
                            <option v-for="(label, key) in EVENT_TYPE" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                        <select :value="filters.severity ?? ''" :aria-label="t('Severity')" @change="filter({ severity: $event.target.value || undefined })">
                            <option value="">{{ t('All severities') }}</option>
                            <option v-for="(s, key) in SEVERITY" :key="key" :value="key">{{ t(s[1]) }}</option>
                        </select>
                        <button class="cx-btn">{{ t('Search') }}</button>
                    </form>
                <ul v-if="events.data.length" class="cx-list">
                    <li v-for="e in events.data" :key="e.id" style="flex-wrap: wrap; align-items: flex-start">
                        <div class="cx-list-main">
                            <span class="cx-chips">
                                <StatusBadge :status="SEVERITY[e.severity]?.[0] ?? 'off'" :label="t(SEVERITY[e.severity]?.[1] ?? e.severity)" />
                                <StatusBadge :status="EVENT_STATUS[e.status]?.[0] ?? 'off'" :label="t(EVENT_STATUS[e.status]?.[1] ?? e.status)" />
                                <StatusBadge v-if="e.needsReview" status="warn" :label="t('Needs review')" />
                                <StatusBadge v-if="e.mode === 'monitor'" status="info" :label="t('Monitor mode')" />
                            </span>
                            <strong>{{ e.title }}</strong>
                            <span>
                                <Link v-if="e.urls.member && e.member" :href="e.urls.member">{{ e.member.name }}</Link>
                                <template v-if="e.policy"> · {{ t('Policy: :name', { name: e.policy }) }}</template>
                                · {{ t(EVENT_TYPE[e.type] ?? e.type) }} · {{ tc('{1} :count time|[2,*] :count times', e.count) }}
                            </span>
                            <small>{{ t('Last seen :time', { time: relative(e.last) }) }} <span class="sr-only">{{ dateTime(e.last) }}</span><template v-if="e.type === 'sharing'"> · {{ t('Risk :score of 100', { score: e.risk }) }}</template></small>
                            <small v-if="e.note">{{ t('Note: :note', { note: e.note }) }}</small>
                            <details v-if="e.signals?.length || e.message || e.sessions?.length">
                                <summary>{{ t('Details') }}<span class="sr-only"> {{ e.title }}</span></summary>
                                <ul v-if="e.signals?.length" class="cx-list">
                                    <li v-for="s in e.signals" :key="s.key"><div class="cx-list-main"><strong>{{ s.label }} (+{{ s.points }})</strong><small>{{ s.why }}</small></div></li>
                                </ul>
                                <p v-if="e.message">{{ e.message }}</p>
                                <pre v-if="e.sessions?.length" class="cx-mono" style="white-space: pre-wrap; overflow: auto">{{ JSON.stringify(e.sessions, null, 2) }}</pre>
                            </details>
                        </div>
                        <div class="cx-actions">
                            <button v-if="e.urls.acknowledge" type="button" class="cx-btn is-sm" @click="post(e.urls.acknowledge)"><CircleCheck :size="14" aria-hidden="true" /> {{ t('Acknowledge') }}<span class="sr-only"> {{ e.title }}</span></button>
                            <button v-if="e.urls.resolve" type="button" class="cx-btn is-sm" @click="post(e.urls.resolve)">{{ t('Resolve') }}<span class="sr-only"> {{ e.title }}</span></button>
                            <button v-if="e.urls.dismiss" type="button" class="cx-btn is-sm" @click="post(e.urls.dismiss)">{{ t('Dismiss') }}<span class="sr-only"> {{ e.title }}</span></button>
                            <button v-if="e.urls.reopen" type="button" class="cx-btn is-sm" @click="post(e.urls.reopen)">{{ t('Reopen') }}<span class="sr-only"> {{ e.title }}</span></button>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else :icon="CircleCheck" :title="t('No events')" :text="t('Nothing needs your attention.')" />
                <template v-if="events.last_page > 1" #footer>
                    <nav class="cx-actions" :aria-label="t('Event pages')">
                        <Link v-if="events.prev_page_url" class="cx-btn" :href="events.prev_page_url" preserve-scroll>{{ t('Previous') }}</Link>
                        <span>{{ t('Page :page of :last', { page: events.current_page, last: events.last_page }) }}</span>
                        <Link v-if="events.next_page_url" class="cx-btn" :href="events.next_page_url" preserve-scroll>{{ t('Next') }}</Link>
                    </nav>
                </template>
            </Panel>

            <Panel v-for="w in widgets" :key="w.key" :title="w.label" :icon="ShieldCheck">
                <p v-if="w.error" class="cx-error" role="alert">{{ w.error }}</p>
                <dl v-else class="cx-kv"><template v-for="[k, v] in widgetRows(w.data)" :key="k"><dt>{{ k }}</dt><dd>{{ typeof v === 'object' ? JSON.stringify(v) : v }}</dd></template></dl>
            </Panel>
        </div>
    </AppShell>
</template>
