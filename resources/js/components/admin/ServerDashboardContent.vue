<script setup>
import { Link } from '@inertiajs/vue3';
import { Activity, Database, HeartPulse, LayoutDashboard, Settings, Users } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import MediaServerCard from './MediaServerCard.vue';
import Panel from './Panel.vue';
import EmptyState from './EmptyState.vue';
import SeriesChart from '../analytics/SeriesChart.vue';
import { dateTime, number } from '../../support/format.js';

const props = defineProps({ server: Object, libraries: Array, capabilities: Array, health: Object, activity: Object, links: Object });
const tab = ref('overview');
const tabs = computed(() => [
    { id: 'overview', label: 'Overview', icon: LayoutDashboard },
    { id: 'users', label: 'Users', icon: Users },
    { id: 'libraries', label: 'Libraries', icon: Database },
    ...(props.server.activityState !== 'restricted' ? [{ id: 'activity', label: 'Activity', icon: Activity }] : []),
    ...(props.health ? [{ id: 'health', label: 'Health', icon: HeartPulse }] : []),
]);
watch(tabs, values => { if (!values.some(item => item.id === tab.value)) tab.value = 'overview'; });
const pct = value => value === null || value === undefined ? '—' : number(value) + '%';
const playback = computed(() => props.activity ? [
    ['Direct Play', props.activity.directPlay], ['Direct Stream', props.activity.directStream],
    ['Transcoding', props.activity.transcode], ['Unknown', props.activity.unknown],
] : []);
const activityLabel = computed(() => ({ unsupported: 'Not supported by this provider', failed: 'Collection unavailable', stale: 'Observation outdated', unknown: 'No observation yet', disabled: 'Server disabled', ok: 'Playback breakdown unavailable' })[props.server.activityState] ?? 'Not measured');
const marks = computed(() => Object.fromEntries((props.health?.latency ?? []).flatMap((point, index) => point.up === false ? [[index, 'fail']] : [])));
</script>

<template>
    <div class="ms-dashboard">
        <nav class="ms-dashboard-nav" aria-label="Server sections">
            <button v-for="item in tabs" :key="item.id" class="cx-btn" :class="{ 'is-primary': tab === item.id }" type="button" :aria-pressed="tab === item.id" @click="tab = item.id"><component :is="item.icon" :size="16" aria-hidden="true" />{{ item.label }}</button>
            <Link :href="links.settings" class="cx-btn"><Settings :size="16" aria-hidden="true" /> Settings</Link>
        </nav>

        <template v-if="tab === 'overview'">
            <div class="cx-grid ms-dashboard-grid">
                <MediaServerCard :server="server" :show-manage="false" />
                <Panel title="Server capabilities" description="Supported by the provider driver; not a live permission test.">
                    <ul class="ms-capabilities"><li v-for="capability in capabilities" :key="capability">{{ capability }}</li></ul>
                    <template #footer><div class="cx-actions"><Link :href="links.settings" class="cx-btn">Connection settings</Link><Link v-if="links.requests" :href="links.requests" class="cx-btn">Request settings</Link></div></template>
                </Panel>
            </div>
            <Panel v-if="server.syncDiagnostics" title="Synchronization" description="Last recorded outcomes; connection checks are separate.">
                <div class="ms-dashboard-metrics">
                    <div v-for="kind in ['libraries', 'users']" :key="kind">
                        <span>{{ kind === 'libraries' ? 'Library catalogue' : 'Member accounts' }}</span>
                        <strong>{{ ({ ok: 'Completed', held: 'Held for safety', failed: 'Failed', partial: 'Partial', running: 'Started' })[server.syncDiagnostics[kind]?.state] || 'Not recorded' }}</strong>
                        <span v-if="server.syncDiagnostics[kind]?.at">{{ dateTime(server.syncDiagnostics[kind].at) }}</span>
                        <span v-if="server.syncDiagnostics[kind]?.affected">{{ number(server.syncDiagnostics[kind].affected) }} need review</span>
                    </div>
                </div>
                <p class="cx-hint">A held or partial synchronization does not count as a successful refresh. The next scheduled sync retries; inspect the server tools if it persists.</p>
                <Link :href="links.settings + '#server-tools'" class="cx-btn">Server tools</Link>
            </Panel>
            <Panel v-if="health" title="Health at a glance">
                <div class="ms-dashboard-metrics">
                    <div><span>24-hour uptime</span><strong>{{ pct(health.uptime['24h']) }}</strong></div>
                    <div><span>7-day uptime</span><strong>{{ pct(health.uptime['7d']) }}</strong></div>
                    <div><span>30-day uptime</span><strong>{{ pct(health.uptime['30d']) }}</strong></div>
                </div>
                <p class="cx-hint">{{ health.samples ? 'Uptime is the share of recorded successful checks, not continuous monitoring.' : 'No health samples in the current chart window.' }}</p>
                <button class="cx-btn" type="button" @click="tab = 'health'">View health history</button>
            </Panel>
        </template>

        <Panel v-else-if="tab === 'users'" title="Server accounts" description="Stored account states and waitlist reservations.">
            <div class="ms-dashboard-metrics">
                <div><span>Active</span><strong>{{ number(server.active) }}</strong></div>
                <div><span>Pending</span><strong>{{ number(server.pending) }}</strong></div>
                <div><span>Disabled</span><strong>{{ number(server.disabled) }}</strong></div>
                <div><span>Reserved seats</span><strong>{{ number(server.held) }}</strong></div>
            </div>
            <p class="cx-hint">These are server accounts, not unique club members. Search linked users, review pending access and import existing remote users.</p>
            <div class="cx-actions"><Link v-if="links.users" :href="links.users" class="cx-btn is-primary">Manage server users</Link><Link :href="links.settings + '#server-tools'" class="cx-btn">Server tools</Link></div>
        </Panel>

        <Panel v-else-if="tab === 'libraries'" title="Stored libraries" :description="number(server.libraries) + ' libraries from the last sync'">
            <EmptyState v-if="!libraries.length" title="No stored libraries" text="Sync the server to load its libraries." :icon="Database" />
            <ul v-else class="ms-library-list"><li v-for="(library, index) in libraries" :key="index"><Database :size="16" aria-hidden="true" /><strong>{{ library.name }}</strong><span>{{ library.kind || 'Unknown type' }}</span></li></ul>
            <p v-if="server.libraries > libraries.length" class="cx-hint">Showing the first {{ libraries.length }} stored libraries.</p>
            <template #footer><div class="cx-actions"><Link v-if="links.libraries" :href="links.libraries" class="cx-btn is-primary">Manage libraries</Link><Link :href="links.settings + '#server-tools'" class="cx-btn">Sync tools</Link></div></template>
        </Panel>

        <Panel v-else-if="tab === 'activity'" title="Playback activity" description="Latest cached observations; no direct connection tests.">
            <template v-if="activity">
                <div class="ms-dashboard-metrics"><div v-for="item in playback" :key="item[0]"><span>{{ item[0] }}</span><strong>{{ number(item[1]) }}</strong></div></div>
                <p class="cx-hint">Sampled {{ dateTime(activity.at) }}. Unknown playback decisions are not treated as Direct Play.</p>
            </template>
            <EmptyState v-else :title="activityLabel" text="No reliable playback breakdown is available." :icon="Activity" />
            <template #footer><Link v-if="links.live" :href="links.live" class="cx-btn">Live activity</Link></template>
        </Panel>

        <template v-else-if="tab === 'health' && health">
            <Panel title="Recorded uptime">
                <div class="ms-dashboard-metrics">
                    <div><span>24 hours</span><strong>{{ pct(health.uptime['24h']) }}</strong></div>
                    <div><span>7 days</span><strong>{{ pct(health.uptime['7d']) }}</strong></div>
                    <div><span>30 days</span><strong>{{ pct(health.uptime['30d']) }}</strong></div>
                </div>
                <p class="cx-hint">Share of recorded successful checks. Gaps do not count as successful checks.</p>
            </Panel>
            <Panel title="Response time" description="Last 24 hourly buckets · UTC">
                <SeriesChart v-if="health.samples && health.latency.some(point => point.ms !== null)" label="Hourly average successful response time" :labels="health.latency.map(point => point.label)" unit=" ms" :height="230" :series="[{ name: 'Response time', data: health.latency.map(point => point.ms), area: true, marks }]" />
                <EmptyState v-else title="No response time measurements" text="No successful response duration is available in this window." />
                <p v-if="health.latency.some(point => point.up === false)" class="cx-hint">Red measured points indicate an hour with at least one failed check. Missing values are gaps.</p>
            </Panel>
            <Panel title="Recent failed checks" description="Latest 10 recorded failures; not current errors.">
                <ul v-if="health.failures.length" class="ms-library-list"><li v-for="(failure, index) in health.failures" :key="index"><HeartPulse :size="16" aria-hidden="true" /><strong>Check failed</strong><span>{{ dateTime(failure.at) }}</span></li></ul>
                <EmptyState v-else title="No recorded failed checks" text="This does not prove that the server was always online." />
                <template #footer><Link v-if="links.health" :href="links.health" class="cx-btn">Server health</Link></template>
            </Panel>
        </template>
    </div>
</template>

<style scoped>
.ms-dashboard { display: grid; gap: 1rem; min-width: 0; }
.ms-dashboard-nav { display: flex; flex-wrap: wrap; gap: .45rem; border-bottom: 1px solid var(--cx-line); padding-bottom: .75rem; }
.ms-dashboard-nav .cx-btn { min-height: 2.75rem; }
.ms-dashboard-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); }
.ms-dashboard-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 8rem), 1fr)); gap: .75rem; }
.ms-dashboard-metrics > div { display: grid; gap: .3rem; padding: .8rem; border: 1px solid var(--cx-line); border-radius: .65rem; min-width: 0; }
.ms-dashboard-metrics span { color: var(--cx-muted); font-size: .8rem; }
.ms-dashboard-metrics strong { font-size: 1.5rem; }
.ms-capabilities { display: flex; flex-wrap: wrap; gap: .45rem; padding: 0; margin: 0; list-style: none; }
.ms-capabilities li { border: 1px solid var(--cx-line); border-radius: .4rem; padding: .35rem .55rem; font-size: .8rem; overflow-wrap: anywhere; }
.ms-library-list { display: grid; gap: .5rem; padding: 0; margin: 0; list-style: none; }
.ms-library-list li { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; padding: .6rem 0; border-bottom: 1px solid var(--cx-line); }
.ms-library-list strong { flex: 1 1 8rem; min-width: 0; overflow-wrap: anywhere; }
.ms-library-list span { color: var(--cx-muted); font-size: .8rem; overflow-wrap: anywhere; }
@media (max-width: 600px) { .ms-dashboard-nav .cx-btn { flex: 1 1 7rem; } .ms-dashboard-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
