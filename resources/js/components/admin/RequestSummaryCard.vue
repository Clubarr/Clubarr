<script setup>
import { Link } from '@inertiajs/vue3';
import { Film, Tv } from '../../../theme/icons.js';
import StatusBadge from './StatusBadge.vue';
import { dateTime, number } from '../../support/format.js';

defineProps({ entry: { type: Object, required: true } });
const sources = { radarr: 'Radarr', sonarr: 'Sonarr', seerr: 'Seerr', unknown: 'Unknown source' };
const states = {
    queued: ['Queued', 'info'], processing: ['Processing', 'info'], partial: ['Partially imported', 'warn'],
    available: ['Imported by Arr', 'ok'], seerr: ['Sent to Seerr', 'info'],
    declined: ['Declined', 'off'], cancelled: ['Cancelled', 'off'], expired: ['Deadline reached', 'warn'], unknown: ['Unknown', 'off'],
};
</script>

<template>
    <article class="rc-request">
        <span class="rc-icon"><component :is="entry.type === 'tv' ? Tv : Film" data-icon-role="metric" aria-hidden="true" /></span>
        <div class="rc-request-main">
            <h3><Link v-if="entry.detailUrl" :href="entry.detailUrl">{{ entry.title }}</Link><template v-else>{{ entry.title }}</template></h3>
            <p>{{ entry.type === 'tv' ? 'Series' : entry.type === 'movie' ? 'Movie' : 'Unknown type' }} · {{ sources[entry.source] || sources.unknown }}<template v-if="entry.server"> · {{ entry.server }}</template></p>
            <p v-if="entry.season !== null || entry.episodes"><template v-if="entry.season !== null">Season {{ entry.season }}</template><template v-if="entry.episodes"> · {{ number(entry.episodes) }} episodes</template></p>
            <p><template v-if="entry.origin === 'wish'">Community wish · </template><template v-if="entry.member">Member: {{ entry.member }} · </template>{{ dateTime(entry.createdAt) }}</p>
        </div>
        <div class="rc-request-state">
            <StatusBadge :status="states[entry.status]?.[1] || 'off'" :label="states[entry.status]?.[0] || 'Unknown'" />
            <StatusBadge v-if="entry.ready" status="ok" label="Playback confirmed" />
            <StatusBadge v-if="entry.attention" status="warn" label="Needs attention" />
            <span>{{ number(entry.cost) }} units<template v-if="entry.refunded"> · {{ number(entry.refunded) }} refunded</template></span>
        </div>
    </article>
</template>

<style scoped src="../../../theme/components/admin/RequestSummaryCard.css"></style>
