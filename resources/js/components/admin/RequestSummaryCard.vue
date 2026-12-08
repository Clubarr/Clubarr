<script setup>
import { Link } from '@inertiajs/vue3';
import { Film, Tv } from 'lucide-vue-next';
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
        <span class="rc-icon"><component :is="entry.type === 'tv' ? Tv : Film" :size="21" aria-hidden="true" /></span>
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

<style scoped>
.rc-request { display: flex; align-items: flex-start; gap: .75rem; min-width: 0; border: 1px solid var(--cx-line); border-radius: .7rem; padding: .85rem; }
.rc-icon { display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; color: var(--cx-accent); background: var(--cx-surface-2); border-radius: .55rem; }
.rc-request-main { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.rc-request h3 a { color: inherit; text-decoration: underline; text-underline-offset: .15em; }
.rc-request h3 { margin: 0 0 .25rem; font-size: .95rem; }
.rc-request p, .rc-request-state > span:not(.cx-status) { margin: .15rem 0; font-size: .78rem; color: var(--cx-muted); }
.rc-request-state { display: grid; justify-items: end; gap: .3rem; max-width: 45%; }
@media (max-width: 600px) { .rc-request { flex-wrap: wrap; } .rc-request-main { flex-basis: calc(100% - 3.25rem); } .rc-request-state { display: flex; flex-wrap: wrap; align-items: center; max-width: 100%; padding-left: 3.25rem; } }
</style>
