<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { CalendarClock, Clock3, Eye, Film, Percent, Server, TrendingUp, UserCheck, UserMinus, UserPlus, UserRoundX, Users } from '../../theme/icons.js';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import AnalyticsNav from '../components/analytics/AnalyticsNav.vue';
import Kpi from '../components/analytics/Kpi.vue';
import PageSkeleton from '../components/analytics/PageSkeleton.vue';
import PeriodBar from '../components/analytics/PeriodBar.vue';
import SeriesChart from '../components/analytics/SeriesChart.vue';
import { withId } from '../support/analytics.js';
import { rankObserved, searchObserved } from '../support/insightsV2.js';
import { date, dateTime, number, relative } from '../support/format.js';
import { locale, t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, period: Object, ranges: Array, summary: Object, profileUrl: String });
const pct = v => (v === null ? null : `${v}%`);
const hours = v => (v === null || v === undefined ? '—' : t(':hours h', { hours: new Intl.NumberFormat(locale(), { maximumFractionDigits: 1 }).format(v) }));
const plays = n => tc('{1} :count play|[2,*] :count plays', n);
const link = id => withId(props.profileUrl, id);
const watcherSearch = ref('');
const watcherRank = ref('plays');
const watchers = computed(() => rankObserved(searchObserved(props.summary?.watchers, watcherSearch.value), watcherRank.value));
</script>

<template>
    <AppShell :title="t('Member analytics')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Insights')" :title="t('Member analytics')" :description="t('How the membership grows and who uses it.')" />
            <AnalyticsNav :urls="urls" :current="current" />
            <PeriodBar :period="period" :ranges="ranges" :url="urls.analyticsMembers" />

            <Deferred data="summary">
                <template #fallback><PageSkeleton :cards="9" /></template>
                <template v-if="summary">
                    <div class="cx-stats">
                        <Kpi :label="t('Members')" :value="number(summary.totals.members)" :icon="Users" />
                        <Kpi :label="t('Active')" :value="number(summary.totals.active)" :icon="UserCheck" />
                        <Kpi :label="t('Inactive')" :value="number(summary.totals.inactive)" :icon="UserMinus" />
                        <Kpi :label="t('New in period')" :value="number(summary.totals.new)" :icon="UserPlus" />
                        <Kpi :label="t('Access ended')" :value="number(summary.totals.ended)" :icon="UserRoundX" />
                        <Kpi :label="t('Ending in 30 days')" :value="number(summary.totals.endingSoon)" :icon="CalendarClock" :tone="summary.totals.endingSoon ? 'warn' : undefined" />
                        <Kpi :label="t('Watching in period')" :value="number(summary.totals.watching)" :icon="Eye" />
                        <Kpi :label="t('Retention')" :value="pct(summary.totals.retention)" :icon="Percent" :hint="t('Needs members who had access when the period began.')" />
                        <Kpi :label="t('Onboarding completed')" :value="pct(summary.totals.onboarding)" :icon="Percent" :hint="t('Needs members who started onboarding.')" />
                    </div>

                    <Panel :title="t('New members')" :icon="TrendingUp">
                        <SeriesChart v-if="summary.growth.length" :label="t('New members per day')" :labels="summary.growth.map(g => g.label)" :series="[{ name: t('New members'), type: 'bar', data: summary.growth.map(g => g.joined) }]" />
                        <EmptyState v-else :icon="UserPlus" :title="t('Nobody joined in this period')" />
                    </Panel>

                    <div class="cx-grid cx-grid-2">
                        <Panel :title="t('Access ending soon')" :description="t('Within the next 30 days.')" :icon="CalendarClock" flush>
                            <ul v-if="summary.endingSoon.length" class="cx-list">
                                <li v-for="m in summary.endingSoon" :key="m.id">
                                    <div class="cx-list-main"><strong><Link v-if="link(m.id)" class="cx-link" :href="link(m.id)">{{ m.name }}</Link><template v-else>{{ m.name }}</template></strong></div>
                                    <span class="cx-list-aside" :title="dateTime(m.at)">{{ date(m.at) }}</span>
                                </li>
                            </ul>
                            <EmptyState v-else :icon="CalendarClock" :title="t('Nobody is ending soon')" />
                        </Panel>
                        <Panel :title="t('Recent activity')" :description="t('Last seen on Clubarr.')" :icon="Clock3" flush>
                            <ul v-if="summary.recent.length" class="cx-list">
                                <li v-for="m in summary.recent" :key="m.id">
                                    <div class="cx-list-main"><strong><Link v-if="link(m.id)" class="cx-link" :href="link(m.id)">{{ m.name }}</Link><template v-else>{{ m.name }}</template></strong></div>
                                    <span class="cx-list-aside" :title="dateTime(m.at)">{{ relative(m.at) }}</span>
                                </li>
                            </ul>
                            <EmptyState v-else :icon="Clock3" :title="t('No activity yet')" />
                        </Panel>
                        <Panel :title="t('Top watchers')" :description="t('Search and sort the returned top watchers.')" :icon="Film" flush>
                            <template #actions><form class="cx-filters" role="search" @submit.prevent><input v-model="watcherSearch" type="search" maxlength="100" :aria-label="t('Search top watchers')" :placeholder="t('Search top watchers')"><select v-model="watcherRank" :aria-label="t('Sort by')"><option value="plays">{{ t('Plays') }}</option><option value="hours">{{ t('Hours watched') }}</option></select></form></template>
                            <ol v-if="watchers.length" class="cx-list">
                                <li v-for="(m, i) in watchers" :key="m.id">
                                    <span class="ca-rank" aria-hidden="true">{{ i + 1 }}</span>
                                    <div class="cx-list-main"><strong><Link v-if="link(m.id)" class="cx-link" :href="link(m.id)">{{ m.name }}</Link><template v-else>{{ m.name }}</template></strong><span>{{ hours(m.hours) }}</span></div>
                                    <span class="cx-list-aside">{{ plays(m.plays) }}</span>
                                </li>
                            </ol>
                            <EmptyState v-else :icon="Film" :title="watcherSearch ? t('No matching watchers') : t('No plays in this period')" />
                        </Panel>
                        <Panel :title="t('Top requesters')" :icon="UserPlus" flush>
                            <ol v-if="summary.requesters.length" class="cx-list">
                                <li v-for="(m, i) in summary.requesters" :key="m.id">
                                    <span class="ca-rank" aria-hidden="true">{{ i + 1 }}</span>
                                    <div class="cx-list-main"><strong><Link v-if="link(m.id)" class="cx-link" :href="link(m.id)">{{ m.name }}</Link><template v-else>{{ m.name }}</template></strong></div>
                                    <span class="cx-list-aside">{{ tc('{1} :count request|[2,*] :count requests', m.requests) }}</span>
                                </li>
                            </ol>
                            <EmptyState v-else :icon="UserPlus" :title="t('No requests in this period')" />
                        </Panel>
                    </div>

                    <Panel :title="t('Members per server')" :icon="Server" flush>
                        <ul v-if="summary.servers.length" class="cx-list">
                            <li v-for="s in summary.servers" :key="s.id"><div class="cx-list-main"><strong>{{ s.name }}</strong><span>{{ s.type }}</span></div><span class="cx-list-aside">{{ tc('{1} :count member|[2,*] :count members', s.members) }}</span></li>
                        </ul>
                        <EmptyState v-else :icon="Server" :title="t('No media servers')" />
                    </Panel>
                </template>
            </Deferred>
        </div>
    </AppShell>
</template>
