<script setup>
import { Activity, BellRing, Server } from 'lucide-vue-next';
import { computed } from 'vue';
import StatusBadge from './StatusBadge.vue';
import { t } from '../../support/i18n.js';
import { number, relative } from '../../support/format.js';

const props = defineProps({ name: String, attention: Array, health: Object, servers: Array, mediaHidden: Boolean });
const counts = computed(() => (props.attention ?? []).reduce((result, item) => {
    result[item.level] = (result[item.level] ?? 0) + 1;
    return result;
}, {}));
const actionable = computed(() => (counts.value.critical ?? 0) + (counts.value.warning ?? 0) + (counts.value.task ?? 0));
const healthy = computed(() => (props.servers ?? []).filter(server => server.status === 'ok').length);
const levels = ['critical', 'warning', 'task', 'info'];
</script>

<template>
    <section class="dashboard-overview" aria-labelledby="dashboard-title">
        <header class="overview-heading">
            <div>
                <span class="cx-eyebrow">{{ name }} · Administration</span>
                <h1 id="dashboard-title">{{ t('Club overview') }}</h1>
                <p>{{ t('Memberships, media servers and daily operations in one place.') }}</p>
            </div>
            <span class="snapshot-label"><Activity :size="16" aria-hidden="true" /> Recorded status</span>
        </header>
        <div class="overview-summary">
            <a href="#dashboard-attention" class="summary-tile" :class="{ 'has-warning': actionable > 0 }">
                <span class="summary-icon"><BellRing :size="20" aria-hidden="true" /></span>
                <div>
                    <span class="summary-label">{{ t('Needs attention') }}</span>
                    <strong v-if="attention === undefined">{{ t('Loading attention') }}</strong>
                    <strong v-else-if="!attention?.length">{{ t('No attention items') }}</strong>
                    <strong v-else>{{ t(':count actionable', { count: number(actionable) }) }}</strong>
                    <span v-if="attention?.length" class="summary-detail">{{ levels.filter(level => counts[level]).map(level => counts[level] + ' ' + t(level)).join(' · ') }}</span>
                    <span v-else-if="attention" class="summary-detail">{{ t('In your permitted overview') }}</span>
                </div>
            </a>
            <a v-if="health !== null" href="#dashboard-system" class="summary-tile">
                <span class="summary-icon"><Activity :size="20" aria-hidden="true" /></span>
                <div><span class="summary-label">{{ t('System health') }}</span><strong v-if="health === undefined">{{ t('Loading system status') }}</strong>
                    <template v-else-if="health"><StatusBadge :status="health.status" /><span class="summary-detail">{{ t('Checked :time', { time: relative(health.checked_at) }) }}</span></template>
                </div>
            </a>
            <a v-if="servers !== null" :href="mediaHidden ? '#dashboard-widget-editor' : '#dashboard-servers'" class="summary-tile">
                <span class="summary-icon"><Server :size="20" aria-hidden="true" /></span>
                <div><span class="summary-label">{{ t('Media servers') }}</span>
                    <strong v-if="servers === undefined">{{ t('Loading server status') }}</strong>
                    <strong v-else-if="!servers.length">{{ t('No configured servers') }}</strong>
                    <strong v-else>{{ t(':count of :total healthy', { count: healthy, total: servers.length }) }}</strong>
                    <span v-if="servers?.length" class="summary-detail">{{ t('From recorded health checks') }}<template v-if="mediaHidden"> · {{ t('widget hidden; edit layout to show') }}</template></span>
                </div>
            </a>
        </div>
        <div v-if="$slots.default" class="overview-actions"><slot /></div>
    </section>
</template>

<style scoped>
.dashboard-overview { overflow-wrap: anywhere; display: grid; gap: 1.15rem; min-width: 0; padding: clamp(1rem, 3vw, 1.6rem); border: 1px solid var(--cx-line); border-radius: 1rem; background: radial-gradient(ellipse at top right, var(--cx-accent-soft), transparent 60%), var(--cx-surface); }
.overview-heading { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem; }
.overview-heading h1 { font-size: clamp(1.65rem, 4vw, 2.4rem); line-height: 1.15; letter-spacing: -.035em; margin: .2rem 0 .45rem; }
.overview-heading p { color: var(--cx-muted); margin: 0; }
.snapshot-label { display: inline-flex; gap: .4rem; align-items: center; color: var(--cx-muted); font-size: .78rem; }
.overview-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .75rem; }
.summary-tile { display: flex; align-items: flex-start; gap: .75rem; min-width: 0; padding: .85rem; border: 1px solid var(--cx-line); border-radius: .75rem; background: var(--cx-surface); color: var(--cx-text); text-decoration: none; transition: border-color .2s, transform .2s; }
.summary-tile:hover { border-color: var(--cx-line-strong); transform: translateY(-2px); }
.summary-icon { display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; border-radius: .7rem; background: var(--cx-surface-2); color: var(--cx-accent-ink); }
.has-warning .summary-icon { background: var(--cx-warn-soft); color: var(--cx-warn); }
.summary-tile > div { display: grid; justify-items: start; gap: .3rem; min-width: 0; }
.summary-label, .summary-detail { color: var(--cx-muted); font-size: .78rem; overflow-wrap: anywhere; }
.summary-tile strong { font-size: 1.08rem; line-height: 1.35; }
.overview-actions { min-width: 0; }
@media (prefers-reduced-motion: reduce) { .summary-tile { transition: none; } .summary-tile:hover { transform: none; } }
</style>
