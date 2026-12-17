<script setup>
import { Activity, BellRing, Server } from '../../../theme/icons.js';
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
            <span class="snapshot-label"><Activity data-icon-role="action" aria-hidden="true" /> Recorded status</span>
        </header>
        <div class="overview-summary">
            <a href="#dashboard-attention" class="summary-tile" :class="{ 'has-warning': actionable > 0 }">
                <span class="summary-icon"><BellRing data-icon-role="heading" aria-hidden="true" /></span>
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
                <span class="summary-icon"><Activity data-icon-role="heading" aria-hidden="true" /></span>
                <div><span class="summary-label">{{ t('System health') }}</span><strong v-if="health === undefined">{{ t('Loading system status') }}</strong>
                    <template v-else-if="health"><StatusBadge :status="health.status" /><span class="summary-detail">{{ t('Checked :time', { time: relative(health.checked_at) }) }}</span></template>
                </div>
            </a>
            <a v-if="servers !== null" :href="mediaHidden ? '#dashboard-widget-editor' : '#dashboard-servers'" class="summary-tile">
                <span class="summary-icon"><Server data-icon-role="heading" aria-hidden="true" /></span>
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

<style scoped src="../../../theme/components/admin/DashboardOverview.css"></style>
