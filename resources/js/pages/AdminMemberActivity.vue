<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Clock3, History, Inbox, MonitorSmartphone, Play, Server, Trash2 } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Heatmap from '../components/analytics/Heatmap.vue';
import Kpi from '../components/analytics/Kpi.vue';
import PeriodBar from '../components/analytics/PeriodBar.vue';
import RankBars from '../components/analytics/RankBars.vue';
import { decisionLabel, decisionTone } from '../support/analytics.js';
import { date, dateTime, number, relative } from '../support/format.js';
import { locale, t, tc } from '../support/i18n.js';
import { requestStatus } from '../support/requestStatus.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, period: Object, ranges: Array, member: Object, activity: Object, events: Array, forgetUrl: String });
const page = usePage();
const here = computed(() => page.url.split('?')[0]);
const plays = n => tc('{1} :count play|[2,*] :count plays', n);
const confirming = ref(false);
const busy = ref(false);
function forget() {
    busy.value = true;
    router.post(props.forgetUrl, {}, { preserveScroll: true, onFinish: () => { busy.value = false; confirming.value = false; } });
}
const eventText = action => action.replace(/[._]/g, ' ').replace(/^./, c => c.toUpperCase());
const a = computed(() => props.activity);
</script>

<template>
    <AppShell :title="member.name" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Member analytics')" :title="member.name" :description="member.email">
                <Link v-if="urls.analyticsMembers" class="cx-btn ca-tall" :href="urls.analyticsMembers"><ArrowLeft data-icon-role="inline" aria-hidden="true" /> {{ t('All members') }}</Link>
                <button v-if="forgetUrl" type="button" class="cx-btn is-danger ca-tall" @click="confirming = true"><Trash2 data-icon-role="inline" aria-hidden="true" /> {{ t('Delete stored viewing history') }}</button>
            </PageHeader>
            <AnalyticsNav :urls="urls" :current="current" />

            <dl class="cx-panel ca-facts">
                <div class="ca-fact"><dt>{{ t('Joined') }}</dt><dd>{{ date(member.joinedAt) }}</dd></div>
                <div class="ca-fact"><dt>{{ t('Access ends') }}</dt><dd>{{ member.endsAt ? date(member.endsAt) : t('No end date') }}</dd></div>
                <div class="ca-fact"><dt>{{ t('Status') }}</dt><dd><StatusBadge :status="member.disabled ? 'off' : 'ok'" :label="member.disabled ? t('Disabled') : t('Active')" /></dd></div>
                <div class="ca-fact"><dt>{{ t('Last seen') }}</dt><dd :title="dateTime(member.lastSeenAt)">{{ member.lastSeenAt ? relative(member.lastSeenAt) : t('Never') }}</dd></div>
            </dl>

            <PeriodBar :period="period" :ranges="ranges" :url="here" />

            <div class="cx-stats">
                <Kpi :label="t('Plays')" :value="number(a.totals.plays)" :icon="Play" />
                <Kpi :label="t('Hours watched')" :value="a.totals.hours === null ? null : number(a.totals.hours)" :icon="Clock3" :hint="t('Only plays where the source reported the watch time are counted.')" />
                <Kpi :label="t('Requests')" :value="number(a.totals.requests)" :icon="Inbox" />
                <Kpi :label="t('Plays in total')" :value="number(a.totals.allPlays)" :icon="History" :detail="t('All stored history')" />
            </div>

            <Panel :title="t('Recent plays')" :icon="Play" flush>
                <div v-if="a.recent.length" class="cx-table-wrap">
                    <table>
                        <thead><tr><th scope="col">{{ t('Title') }}</th><th scope="col">{{ t('Server') }}</th><th scope="col">{{ t('Device') }}</th><th scope="col">{{ t('Playback type') }}</th><th scope="col">{{ t('Watched') }}</th><th scope="col">{{ t('When') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(p, i) in a.recent" :key="i">
                                <th scope="row" class="activity-title">{{ p.title }}<span v-if="p.episode" class="cx-hint"> · {{ p.episode }}</span></th>
                                <td>{{ p.server }}</td><td>{{ p.device ?? '—' }}</td>
                                <td><StatusBadge :status="decisionTone(p.decision)" :label="t(decisionLabel(p.decision))" /></td>
                                <td>{{ p.minutes === null ? '—' : t(':minutes min', { minutes: number(p.minutes) }) }}</td>
                                <td :title="dateTime(p.at)">{{ relative(p.at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="Play" :title="t('No stored plays')" :text="t('Plays appear here once Clubarr has seen or imported them.')" />
            </Panel>

            <div class="cx-grid cx-grid-2">
                <Panel :title="t('Most played')" :icon="Play" flush>
                    <RankBars v-if="a.titles.length" :items="a.titles.map(x => ({ label: x.name, value: x.plays, text: plays(x.plays) }))" />
                    <EmptyState v-else :icon="Play" :title="t('No plays in this period')" />
                </Panel>
                <Panel :title="t('Devices')" :icon="MonitorSmartphone" flush>
                    <RankBars v-if="a.devices.length" :items="a.devices.map(x => ({ label: x.name, value: x.plays, text: plays(x.plays) }))" />
                    <EmptyState v-else :icon="MonitorSmartphone" :title="t('No device data')" />
                </Panel>
                <Panel :title="t('When they watch')" :icon="Clock3">
                    <Heatmap v-if="a.totals.plays" :data="a.heatmap" :label="t('Plays by weekday and hour')" />
                    <EmptyState v-else :icon="Clock3" :title="t('No plays in this period')" />
                </Panel>
                <Panel :title="t('Requests')" :icon="Inbox" flush>
                    <ul v-if="a.requests.length" class="cx-list">
                        <li v-for="(r, i) in a.requests" :key="i">
                            <div class="cx-list-main"><strong>{{ r.title }}</strong><span>{{ [r.type, date(r.at)].filter(Boolean).join(' · ') }}</span></div>
                            <StatusBadge status="info" :label="requestStatus(r.status || 'unknown').label" />
                        </li>
                    </ul>
                    <EmptyState v-else :icon="Inbox" :title="t('No requests')" />
                </Panel>
                <Panel :title="t('Server accounts')" :icon="Server" flush>
                    <ul v-if="a.accounts.length" class="cx-list">
                        <li v-for="(acc, i) in a.accounts" :key="i"><div class="cx-list-main"><strong>{{ acc.server }}</strong><span>{{ [acc.type, acc.username].filter(Boolean).join(' · ') }}</span></div><span class="cx-list-aside">{{ acc.status }}</span></li>
                    </ul>
                    <EmptyState v-else :icon="Server" :title="t('No server accounts')" />
                </Panel>
                <Panel :title="t('Membership events')" :icon="History" flush>
                    <ul v-if="events.length" class="cx-list">
                        <li v-for="(e, i) in events" :key="i"><div class="cx-list-main"><strong>{{ eventText(e.action) }}</strong></div><span class="cx-list-aside" :title="dateTime(e.at)">{{ relative(e.at) }}</span></li>
                    </ul>
                    <EmptyState v-else :icon="History" :title="t('No events')" />
                </Panel>
            </div>

            <ConfirmDialog v-if="forgetUrl" :open="confirming" :busy="busy" danger :title="t('Delete stored viewing history')" :confirm-label="t('Delete history')" :cancel-label="t('Cancel')" @close="confirming = false" @confirm="forget">
                <p>{{ t('This removes every play Clubarr has stored for :name. It cannot be undone, and totals for the whole club change.', { name: member.name }) }}</p>
            </ConfirmDialog>
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminMemberActivity.css"></style>
