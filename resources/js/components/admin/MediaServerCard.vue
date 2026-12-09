<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Clock, Database, Gauge, Play, Server, Users } from 'lucide-vue-next';
import { computed } from 'vue';
import StatusBadge from './StatusBadge.vue';
import { dateTime, duration, number } from '../../support/format.js';

const props = defineProps({ server: { type: Object, required: true }, showManage: { type: Boolean, default: true } });
const statuses = {
    online: ['ok', 'Online'], attention: ['fail', 'Needs attention'], stale: ['warn', 'Stale observation'],
    unchecked: ['info', 'Awaiting check'], disabled: ['off', 'Disabled'],
};
const activity = { unsupported: 'Not supported', failed: 'Unavailable', stale: 'Outdated', unknown: 'Not measured', disabled: 'Disabled' };
const percent = computed(() => props.server.capacity > 0 ? Math.min(100, Math.max(0, props.server.occupied / props.server.capacity * 100)) : 0);
</script>

<template>
    <article class="cx-panel ms-card" :class="'ms-' + server.type">
        <header class="ms-card-header">
            <span class="ms-provider-icon"><Server :size="23" aria-hidden="true" /></span>
            <div class="ms-identity">
                <h2>{{ server.name }}</h2>
                <p>{{ server.provider }}<template v-if="server.version"> · {{ server.version }}</template></p>
            </div>
            <StatusBadge :status="statuses[server.status]?.[0] ?? 'info'" :label="statuses[server.status]?.[1] ?? 'Unknown'" />
        </header>
        <div class="ms-card-content">
            <div class="ms-metrics">
                <div><span class="cx-hint"><Database :size="14" aria-hidden="true" /> Libraries</span><strong>{{ number(server.libraries) }}</strong></div>
                <div><span class="cx-hint"><Gauge :size="14" aria-hidden="true" /> Response time</span><strong>{{ duration(server.responseMs) }}</strong></div>
                <div v-if="server.activityState !== 'restricted'"><span class="cx-hint"><Play :size="14" aria-hidden="true" /> Active streams</span><strong>{{ server.activityState === 'ok' ? number(server.streams) : (activity[server.activityState] ?? 'Not measured') }}</strong><small v-if="server.activitySource">{{ server.activitySource === 'tracearr' ? 'Tracearr' : 'Native API' }}<template v-if="server.activityFallback"> · Fallback</template></small></div>
            </div>
            <section class="ms-capacity" :aria-label="'Capacity for ' + server.name">
                <div class="ms-capacity-head"><span><Users :size="15" aria-hidden="true" /> Occupied seats</span><strong>{{ number(server.occupied) + (server.capacity !== null ? ' / ' + number(server.capacity) : ' · Unlimited') }}</strong></div>
                <div v-if="server.capacity !== null" class="ms-meter" :class="{ 'is-full': server.full }" role="progressbar" aria-label="Seat capacity" :aria-valuenow="Math.min(server.occupied, server.capacity)" :aria-valuemax="server.capacity" :aria-valuemin="0" :aria-valuetext="server.occupied + ' of ' + server.capacity + ' seats occupied'">
                    <div :style="{ width: percent + '%' }"></div>
                </div>
                <dl class="ms-seat-breakdown">
                    <div><dt>Active</dt><dd>{{ number(server.active) }}</dd></div>
                    <div><dt>Pending</dt><dd>{{ number(server.pending) }}</dd></div>
                    <div><dt>Reserved</dt><dd>{{ number(server.held) }}</dd></div>
                    <div><dt>Disabled</dt><dd>{{ number(server.disabled) }}</dd></div>
                </dl>
                <p v-if="server.full" class="ms-full">Full · no additional seats available</p>
            </section>
        </div>
        <footer class="ms-card-footer">
            <div class="ms-times"><span><Clock :size="13" aria-hidden="true" /> Check: {{ server.checkedAt ? dateTime(server.checkedAt) : 'Never' }}</span><span>Sync: {{ server.syncedAt ? dateTime(server.syncedAt) : 'Never' }}</span></div>
            <Link v-if="showManage" :href="server.manage" class="cx-btn">Manage <ArrowRight :size="15" aria-hidden="true" /></Link>
        </footer>
    </article>
</template>

<style scoped>
.ms-card { --provider: var(--cx-accent); display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.ms-plex { --provider: #d7a348; }
.ms-jellyfin { --provider: #747de7; }
.ms-emby { --provider: #53a76b; }
.ms-silo { --provider: #3a98bf; }
.ms-card-header { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: 1rem; border-bottom: 1px solid var(--cx-line); }
.ms-provider-icon { display: grid; place-items: center; width: 2.8rem; height: 2.8rem; border-radius: .7rem; color: var(--provider); background: color-mix(in srgb, var(--provider) 12%, var(--cx-surface)); flex: none; }
.ms-identity { flex: 1 1 8rem; min-width: 0; }
.ms-identity h2 { font-size: 1.05rem; margin: 0; }
.ms-identity p { margin: .15rem 0 0; color: var(--cx-muted); font-size: .8rem; }
.ms-card-content { display: grid; gap: 1rem; padding: 1rem; flex: 1; }
.ms-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 6rem), 1fr)); gap: .75rem; }
.ms-metrics > div { min-width: 0; display: grid; gap: .2rem; }
.ms-metrics strong { font-size: 1.15rem; overflow-wrap: anywhere; }
.ms-metrics span, .ms-capacity-head > span, .ms-times span { display: flex; align-items: center; gap: .35rem; }
.ms-capacity { border: 1px solid var(--cx-line); border-radius: .65rem; padding: .8rem; display: grid; gap: .65rem; }
.ms-capacity-head { display: flex; justify-content: space-between; align-items: center; gap: .5rem; flex-wrap: wrap; font-size: .85rem; }
.ms-meter { height: .45rem; border-radius: 999px; overflow: hidden; background: var(--cx-line); }
.ms-meter > div { height: 100%; background: var(--provider); border-radius: inherit; }
.ms-meter.is-full > div { background: var(--cx-warn); }
.ms-seat-breakdown { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .35rem; margin: 0; }
.ms-seat-breakdown dt { font-size: .72rem; color: var(--cx-muted); }
.ms-seat-breakdown dd { margin: .15rem 0 0; font-size: 1rem; font-weight: 650; }
.ms-full { color: var(--cx-warn); margin: 0; font-size: .8rem; }
.ms-card-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .85rem 1rem; border-top: 1px solid var(--cx-line); }
.ms-times { display: grid; gap: .2rem; min-width: 0; color: var(--cx-muted); font-size: .75rem; }
.ms-card-footer .cx-btn { min-height: 2.75rem; }
@media (max-width: 520px) { .ms-seat-breakdown { grid-template-columns: repeat(2, minmax(0, 1fr)); } .ms-card-footer .cx-btn { width: 100%; } }
</style>
