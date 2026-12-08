<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import {
    Activity, ArrowUpRight, Plug, BellRing, CalendarClock, CircleAlert, CirclePlay, ClipboardList, Database, DatabaseBackup, Info, ListTodo, Megaphone,
    OctagonAlert, Server, ShieldCheck, Sparkles, Ticket, TrendingUp, UserPlus, Users, UserX,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import BarChart from '../components/admin/BarChart.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import DashboardOverview from '../components/admin/DashboardOverview.vue';
import DashboardWidgetGrid from '../components/admin/DashboardWidgetGrid.vue';
import Panel from '../components/admin/Panel.vue';
import Skeleton from '../components/admin/Skeleton.vue';
import Stat from '../components/admin/Stat.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { date, number, relative } from '../support/format.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, quickActions: Array,
    memberships: Object, admissions: Object, requests: Object, growth: Object, backups: Object,
    servers: Array, pluginWidgets: Array, health: Object, attention: Array, jobs: Object, activity: Array, watching: Array, addServer: String, auditUrl: String,
});

const actionIcons = { ticket: Ticket, 'user-plus': UserPlus, megaphone: Megaphone, database: DatabaseBackup, server: Server, activity: Activity };
const levelIcons = { critical: OctagonAlert, warning: CircleAlert, task: ClipboardList, info: Info };
const levelLabels = { critical: 'Critical', warning: 'Warning', task: 'To do', info: 'Info' };
const componentLabels = { database: 'Database', queue: 'Queue workers', scheduler: 'Scheduler', media_servers: 'Media servers', integrations: 'Integrations', backups: 'Backups', disk: 'Disk space' };

const growthData = computed(() => (props.growth?.weeks ?? []).map(w => ({ label: w.label, values: { value: w.value } })));
const requestData = computed(() => (props.requests?.weeks ?? []).map(w => ({ label: w.label, values: { value: w.value } })));
const jobData = computed(() => Object.entries(props.jobs?.daily ?? {}).map(([day, v]) => ({ label: date(day).replace(/,? \d{4}$/, ''), values: v })));
const jobTotals = computed(() => jobData.value.reduce((t, d) => ({ done: t.done + d.values.done, failed: t.failed + d.values.failed }), { done: 0, failed: 0 }));
const growthTotal = computed(() => (props.growth?.weeks ?? []).reduce((sum, w) => sum + w.value, 0));
const requestTotal = computed(() => (props.requests?.weeks ?? []).reduce((sum, w) => sum + w.value, 0));
const attentionCounts = computed(() => (props.attention ?? []).reduce((c, row) => ({ ...c, [row.level]: (c[row.level] ?? 0) + 1 }), {}));
const external = url => typeof window !== 'undefined' && new URL(url, window.location.href).origin !== window.location.origin;
const humanAction = action => action.replace(/[._]/g, ' ').replace(/^\w/, c => c.toUpperCase());
</script>

<template>
    <AppShell title="Overview" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="dashboard-v2">
        <DashboardOverview :name="site.name" :attention="attention" :health="health" :servers="servers">
            <nav v-if="quickActions?.length || addServer" class="cx-actions dashboard-quick-actions" aria-label="Quick actions">
                <a v-if="addServer" class="cx-btn is-primary" :href="addServer"><Server :size="16" /> Add your first media server</a>
                <Link v-for="action in quickActions" :key="action.label" class="cx-btn" :href="action.url">
                    <component :is="actionIcons[action.icon] ?? ArrowUpRight" :size="16" aria-hidden="true" />{{ action.label }}
                </Link>
            </nav>
        </DashboardOverview>

        <DashboardWidgetGrid :data="{ memberships, admissions, requests, backups, growth, jobs, pluginWidgets, activity }">
            <template #metrics>
        <section class="dashboard-section" aria-labelledby="dashboard-metrics">
            <div class="dashboard-section-heading"><div><span class="cx-eyebrow">Club performance</span><h2 id="dashboard-metrics">Key figures</h2></div><span>Saved membership and request data</span></div>
        <Deferred :data="['memberships', 'admissions', 'requests', 'backups']">
            <template #fallback>
                <div class="cx-stats dashboard-metrics"><div v-for="n in 6" :key="n" class="cx-stat"><Skeleton :lines="2" label="Loading numbers" /></div></div>
            </template>
            <div class="cx-stats dashboard-metrics">
                <template v-if="memberships">
                    <Stat label="Active memberships" :icon="Users" :value="memberships.active" :detail="`${number(memberships.new30)} new in 30 days`" :href="memberships.url" />
                    <Stat label="Ending within 7 days" :icon="CalendarClock" :value="memberships.expiring7" :detail="`${number(memberships.expiring30)} within 30 days`"
                        :tone="memberships.expiring7 > 0 ? 'warn' : null" />
                    <Stat label="Expired" :icon="UserX" :value="memberships.expired" :detail="`${number(memberships.paused)} paused · ${number(memberships.disabled)} disabled`" />
                </template>
                <Stat v-if="admissions?.invitations" label="Open invitations" :icon="Ticket" :value="admissions.invitations.open"
                    :detail="`${number(admissions.invitations.used30)} used in 30 days`" :href="admissions.invitations.url" />
                <Stat v-if="admissions?.waitlist" label="Waiting list" :icon="ClipboardList" :value="admissions.waitlist.waiting"
                    :detail="`${number(admissions.waitlist.applications)} applications to review`" :href="admissions.waitlist.url"
                    :tone="admissions.waitlist.failed > 0 ? 'warn' : null" />
                <Stat v-if="requests" label="Active requests" :icon="Sparkles" :value="requests.active"
                    :detail="requests.failing ? `${number(requests.failing)} with errors` : `${number(requests.last30)} in 30 days`" :href="requests.url ?? undefined"
                    :tone="requests.failing ? 'warn' : null" />
                <Stat v-if="backups" label="Backups" :icon="Database" :value="backups.count"
                    :detail="backups.newest ? `Newest ${relative(backups.newest)}` : 'No backup yet'" :href="backups.url" :tone="backups.newest ? null : 'warn'" />
            </div>
        </Deferred>

        </section>
            </template>
            <template #operations>
        <section class="dashboard-section" aria-labelledby="dashboard-operations">
            <div class="dashboard-section-heading"><div><span class="cx-eyebrow">Operations</span><h2 id="dashboard-operations">Attention &amp; system</h2></div><span>Prioritized by the existing health engine</span></div>
        <div class="dashboard-operations">
            <Panel id="dashboard-attention" title="Needs attention" :icon="BellRing" flush>
                <template #actions>
                    <span v-for="(count, level) in attentionCounts" :key="level" class="cx-status" :class="{ 'is-fail': level === 'critical', 'is-warn': level === 'warning', 'is-info': level === 'info' }">
                        {{ count }} {{ levelLabels[level].toLowerCase() }}
                    </span>
                </template>
                <Deferred data="attention">
                    <template #fallback><Skeleton :lines="4" label="Loading what needs attention" /></template>
                    <ul v-if="attention?.length" class="cx-list">
                        <li v-for="row in attention" :key="row.title">
                            <span class="cx-attention-icon" :class="`is-${row.level}`" :title="levelLabels[row.level]">
                                <component :is="levelIcons[row.level]" :size="16" aria-hidden="true" />
                                <span class="sr-only">{{ levelLabels[row.level] }}:</span>
                            </span>
                            <div class="cx-list-main"><strong>{{ row.title }}</strong><span>{{ row.detail }}</span></div>
                            <component :is="external(row.url) ? 'a' : Link" v-if="row.url" class="cx-btn is-sm" :href="row.url"
                                v-bind="external(row.url) ? { target: '_blank', rel: 'noopener' } : {}">{{ row.action ?? 'Open' }}</component>
                        </li>
                    </ul>
                    <EmptyState v-else :icon="ShieldCheck" title="All clear" text="Nothing is waiting for you right now." />
                </Deferred>
            </Panel>

            <Panel v-if="health !== null" id="dashboard-system" title="System" :icon="Activity" flush>
                <template #actions><Link v-if="urls.system" class="cx-link" :href="urls.system">Details</Link></template>
                <Deferred data="health">
                    <template #fallback><Skeleton :lines="5" label="Loading system status" /></template>
                    <template v-if="health">
                        <ul class="cx-list">
                            <li v-for="part in health.components" :key="part.key">
                                <div class="cx-list-main"><strong>{{ componentLabels[part.key] ?? part.key }}</strong></div>
                                <StatusBadge :status="part.status" />
                            </li>
                        </ul>
                    </template>
                </Deferred>
                <template #footer>
                    <Deferred data="health">
                        <template #fallback>…</template>
                        <span v-if="health">
                            Clubarr {{ health.update.current }}
                            <template v-if="health.update.available"> · <a class="cx-link" :href="health.update.url" target="_blank" rel="noopener">{{ health.update.latest }} available</a></template>
                            <template v-else-if="health.update.checking"> · up to date</template>
                            · checked {{ relative(health.checked_at) }}
                        </span>
                    </Deferred>
                </template>
            </Panel>
        </div>

        </section>
            </template>
            <template #trends>
        <section v-if="growth !== null || requests !== null || jobs !== null" class="dashboard-section" aria-labelledby="dashboard-trends">
            <div class="dashboard-section-heading"><div><span class="cx-eyebrow">Analytics</span><h2 id="dashboard-trends">Growth &amp; trends</h2></div><span>Recorded history</span></div>
        <div class="cx-grid cx-grid-3">
            <Panel v-if="growth !== null" title="New members" :icon="TrendingUp" description="Per week, last 12 weeks">
                <Deferred data="growth">
                    <template #fallback><Skeleton :lines="5" label="Loading chart" /></template>
                    <BarChart v-if="growthTotal" :data="growthData" :series="[{ key: 'value', label: 'New members' }]" title="New members per week, last 12 weeks" />
                    <EmptyState v-else title="No new members yet" text="New sign-ups in the last 12 weeks appear here." />
                </Deferred>
            </Panel>
            <Panel v-if="requests !== null" title="Requests" :icon="Sparkles" description="Per week, last 12 weeks">
                <Deferred data="requests">
                    <template #fallback><Skeleton :lines="5" label="Loading chart" /></template>
                    <BarChart v-if="requestTotal" :data="requestData" :series="[{ key: 'value', label: 'Requests' }]" title="Requests per week, last 12 weeks" />
                    <EmptyState v-else title="No requests yet" text="Requests from members in the last 12 weeks appear here." />
                </Deferred>
            </Panel>
            <Panel v-if="jobs !== null" title="Background jobs" :icon="ListTodo" description="Per day, last 14 days">
                <template #actions><Link v-if="urls.jobs" class="cx-link" :href="urls.jobs">Open</Link></template>
                <Deferred data="jobs">
                    <template #fallback><Skeleton :lines="5" label="Loading chart" /></template>
                    <BarChart v-if="jobTotals.done + jobTotals.failed" :data="jobData" title="Background jobs per day, last 14 days"
                        :series="[{ key: 'done', label: 'Finished' }, { key: 'failed', label: 'Failed', tone: 'fail' }]" />
                    <EmptyState v-else title="No jobs recorded yet" text="Jobs are recorded as the queue workers run them." />
                </Deferred>
            </Panel>
        </div>
        </section>
            </template>
            <template #plugins>
        <Deferred v-if="pluginWidgets !== null" data="pluginWidgets">
            <template #fallback><span class="sr-only" role="status">Loading plugin cards</span></template>
            <section v-if="pluginWidgets?.length" aria-label="From plugins">
                <h2 class="cx-eyebrow">From plugins</h2>
                <div class="cx-stats">
                    <component :is="widget.data?.url ? 'a' : 'div'" v-for="widget in pluginWidgets" :key="widget.key" class="cx-stat" :class="widget.error ? 'is-fail' : null"
                        v-bind="widget.data?.url ? { href: widget.data.url, ...(external(widget.data.url) ? { target: '_blank', rel: 'noopener noreferrer' } : {}) } : {}">
                        <span class="cx-stat-label"><Plug :size="15" aria-hidden="true" />{{ widget.label }}</span>
                        <template v-if="widget.error"><strong class="cx-stat-value">Error</strong><span class="cx-stat-detail">{{ widget.plugin }} could not show this card: {{ widget.error }}</span></template>
                        <template v-else>
                            <strong v-if="widget.data?.value !== undefined" class="cx-stat-value">{{ widget.data.value }}</strong>
                            <span v-if="widget.data?.detail" class="cx-stat-detail">{{ widget.data.detail }}</span>
                            <span v-if="widget.data?.text" class="cx-stat-detail">{{ widget.data.text }}</span>
                            <span v-for="([label, value], i) in widget.data?.items ?? []" :key="i" class="cx-stat-detail">{{ label }}: {{ value }}</span>
                            <span class="cx-stat-detail">{{ widget.plugin }}</span>
                        </template>
                    </component>
                </div>
            </section>
        </Deferred>
            </template>
            <template #media>
        <section class="dashboard-section" aria-labelledby="dashboard-media">
            <div class="dashboard-section-heading"><div><span class="cx-eyebrow">Media</span><h2 id="dashboard-media">Servers &amp; streaming</h2></div><span>Latest available observations</span></div>
            <div class="dashboard-operations">
            <Panel v-if="servers !== null" id="dashboard-servers" title="Media servers" :icon="Server" description="Latest recorded server checks">
                <template #actions><Link v-if="urls.servers" class="cx-link" :href="urls.servers">Manage</Link></template>
                <Deferred data="servers">
                    <template #fallback><Skeleton :lines="3" /></template>
                    <div v-if="servers?.length" class="dashboard-server-grid">
                        <article v-for="server in servers" :key="server.id" class="dashboard-server">
                            <div class="dashboard-server-heading">
                                <span class="cx-eyebrow">{{ server.type }}</span>
                                <Link v-if="server.url" class="cx-link" :href="server.url">{{ server.name }}</Link><strong v-else>{{ server.name }}</strong>
                                <span class="dashboard-server-detail">{{ number(server.members) }} active linked accounts</span>
                                <span class="dashboard-server-detail">Checked {{ relative(server.lastChecked) }} · synced {{ relative(server.lastSynced) }}</span>
                                <small v-if="server.error" class="cx-error">{{ server.error }}</small>
                            </div>
                            <StatusBadge :status="server.status" />
                        </article>
                    </div>
                    <EmptyState v-else :icon="Server" title="No media servers" text="Add a media server to start inviting members." />
                </Deferred>
            </Panel>
            <Panel title="Recent stream snapshot" :icon="CirclePlay" description="Up to 8 reported streams; not a complete live count" flush>
                <Deferred data="watching">
                    <template #fallback><Skeleton :lines="3" label="Loading streams" /></template>
                    <ul v-if="watching?.length" class="cx-list">
                        <li v-for="(stream, index) in watching" :key="index">
                            <CirclePlay :size="17" aria-hidden="true" />
                            <div class="cx-list-main"><strong>{{ stream.title }}</strong><span>{{ stream.who }}<template v-if="stream.player"> · {{ stream.player }}</template></span></div>
                        </li>
                    </ul>
                    <EmptyState v-else :icon="CirclePlay" title="No streams reported" text="An empty snapshot does not prove that every server is idle." />
                </Deferred>
            </Panel>
            </div>
        </section>
            </template>
            <template #members>
        <section v-if="memberships !== null || activity !== null" class="dashboard-section" aria-labelledby="dashboard-members">
            <div class="dashboard-section-heading"><div><span class="cx-eyebrow">Membership</span><h2 id="dashboard-members">Upcoming &amp; recent activity</h2></div></div>
            <div class="cx-grid cx-grid-2">
            <Panel v-if="memberships !== null" title="Memberships ending soon" :icon="CalendarClock" flush>
                <Deferred data="memberships">
                    <template #fallback><Skeleton :lines="4" /></template>
                    <ul v-if="memberships?.upcoming?.length" class="cx-list">
                        <li v-for="member in memberships.upcoming" :key="member.id">
                            <div class="cx-list-main">
                                <Link v-if="member.url" class="cx-link" :href="member.url">{{ member.name }}</Link><strong v-else>{{ member.name }}</strong>
                            </div>
                            <span class="cx-list-aside" :title="date(member.ends)">{{ relative(member.ends) }}</span>
                        </li>
                    </ul>
                    <EmptyState v-else :icon="CalendarClock" title="Nothing ends in the next 30 days" />
                </Deferred>
            </Panel>
            <Panel v-if="activity !== null" title="Recent activity" :icon="ClipboardList" flush>
                <template #actions><Link v-if="auditUrl" class="cx-link" :href="auditUrl">Audit log</Link></template>
                <Deferred data="activity">
                    <template #fallback><Skeleton :lines="5" /></template>
                    <ul v-if="activity?.length" class="cx-list">
                        <li v-for="event in activity" :key="event.id">
                            <div class="cx-list-main"><strong>{{ humanAction(event.action) }}</strong><span>{{ event.actor ?? 'System' }}</span></div>
                            <span class="cx-list-aside">{{ relative(event.at) }}</span>
                        </li>
                    </ul>
                    <EmptyState v-else title="No activity yet" />
                </Deferred>
            </Panel>
            </div>
        </section>
            </template>
        </DashboardWidgetGrid>
        </div>
    </AppShell>
</template>

<style scoped>
.dashboard-v2 { display: grid; gap: 1.4rem; min-width: 0; }
.dashboard-section { display: grid; gap: .75rem; min-width: 0; }
.dashboard-section-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: .5rem 1rem; flex-wrap: wrap; }
.dashboard-section-heading h2 { font-size: 1.2rem; margin: 0; letter-spacing: -.015em; }
.dashboard-section-heading > span { font-size: .78rem; color: var(--cx-muted); }
.dashboard-operations { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: 1rem; min-width: 0; align-items: start; }
.dashboard-metrics { grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: .75rem; }
.dashboard-metrics :deep(.cx-stat) { gap: .55rem; padding: 1rem; border-radius: .85rem; transition: border-color .2s, transform .2s; }
.dashboard-metrics :deep(a.cx-stat:hover) { transform: translateY(-2px); border-color: var(--cx-accent); }
.dashboard-metrics :deep(.cx-stat-value) { font-size: clamp(1.8rem, 3vw, 2.15rem); font-variant-numeric: tabular-nums; }
.dashboard-metrics :deep(.cx-stat-label) { align-items: flex-start; }
.dashboard-quick-actions { flex-wrap: wrap; }
.dashboard-server-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; }
.dashboard-server { display: grid; gap: .75rem; padding: .85rem; min-width: 0; border: 1px solid var(--cx-line); border-radius: .75rem; background: var(--cx-surface-2); overflow-wrap: anywhere; }
.dashboard-server-heading { display: grid; gap: .35rem; min-width: 0; }
.dashboard-server-heading :deep(.cx-link) { font-weight: 650; }
.dashboard-server-detail { font-size: .78rem; color: var(--cx-muted); }
.dashboard-v2 :deep(.cx-panel) { border-radius: .85rem; min-width: 0; }
.dashboard-v2 :deep(.cx-panel-head) { flex-wrap: wrap; }
.dashboard-v2 :deep(.cx-list-main) { min-width: 0; overflow-wrap: anywhere; }
.dashboard-v2 :deep(.cx-list > li) { flex-wrap: wrap; }
.dashboard-v2 :deep(.cx-chart) { max-width: 100%; min-width: 0; }
@media (max-width: 40rem) {
    .dashboard-v2 { gap: 1rem; }
    .dashboard-metrics { grid-template-columns: repeat(auto-fit, minmax(min(100%, 8.5rem), 1fr)); }
    .dashboard-quick-actions :deep(.cx-btn) { min-height: 44px; white-space: normal; }
    .dashboard-v2 :deep(.cx-list > li > .cx-btn) { margin-left: auto; }
}
@media (prefers-reduced-motion: reduce) {
    .dashboard-metrics :deep(.cx-stat) { transition: none; }
    .dashboard-metrics :deep(a.cx-stat:hover) { transform: none; }
}
</style>
