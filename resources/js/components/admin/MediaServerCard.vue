<script setup>
import { meter } from '../../../theme/measurements.js';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Clock, Database, Gauge, Play, Server, Users } from '../../../theme/icons.js';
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
            <span class="ms-provider-icon"><Server data-icon-role="provider" aria-hidden="true" /></span>
            <div class="ms-identity">
                <h2>{{ server.name }}</h2>
                <p>{{ server.provider }}<template v-if="server.version"> · {{ server.version }}</template></p>
            </div>
            <StatusBadge :status="statuses[server.status]?.[0] ?? 'info'" :label="statuses[server.status]?.[1] ?? 'Unknown'" />
        </header>
        <div class="ms-card-content">
            <div class="ms-metrics">
                <div><span class="cx-hint"><Database data-icon-role="hint" aria-hidden="true" /> Libraries</span><strong>{{ number(server.libraries) }}</strong></div>
                <div><span class="cx-hint"><Gauge data-icon-role="hint" aria-hidden="true" /> Response time</span><strong>{{ duration(server.responseMs) }}</strong></div>
                <div v-if="server.activityState !== 'restricted'"><span class="cx-hint"><Play data-icon-role="hint" aria-hidden="true" /> Active streams</span><strong>{{ server.activityState === 'ok' ? number(server.streams) : (activity[server.activityState] ?? 'Not measured') }}</strong><small v-if="server.activitySource">{{ server.activitySource === 'tracearr' ? 'Tracearr' : 'Native API' }}<template v-if="server.activityFallback"> · Fallback</template></small></div>
            </div>
            <section class="ms-capacity" :aria-label="'Capacity for ' + server.name">
                <div class="ms-capacity-head"><span><Users data-icon-role="inline" aria-hidden="true" /> Occupied seats</span><strong>{{ number(server.occupied) + (server.capacity !== null ? ' / ' + number(server.capacity) : ' · Unlimited') }}</strong></div>
                <div v-if="server.capacity !== null" class="ms-meter" :class="{ 'is-full': server.full }" role="progressbar" aria-label="Seat capacity" :aria-valuenow="Math.min(server.occupied, server.capacity)" :aria-valuemax="server.capacity" :aria-valuemin="0" :aria-valuetext="server.occupied + ' of ' + server.capacity + ' seats occupied'">
                    <div :style="meter(percent)"></div>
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
            <div class="ms-times"><span><Clock data-icon-role="metadata" aria-hidden="true" /> Check: {{ server.checkedAt ? dateTime(server.checkedAt) : 'Never' }}</span><span>Sync: {{ server.syncedAt ? dateTime(server.syncedAt) : 'Never' }}</span></div>
            <Link v-if="showManage" :href="server.manage" class="cx-btn">Manage <ArrowRight data-icon-role="inline" aria-hidden="true" /></Link>
        </footer>
    </article>
</template>

<style scoped src="../../../theme/components/admin/MediaServerCard.css"></style>
