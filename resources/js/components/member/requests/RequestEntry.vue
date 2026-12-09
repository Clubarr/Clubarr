<script setup>
import { Link } from '@inertiajs/vue3';
import { Bell, Play } from 'lucide-vue-next';
import { computed } from 'vue';
import { mark, t, tc } from '../../../support/i18n.js';
import { requestStatus } from '../../../support/requestStatus.js';
import MxPoster from '../MxPoster.vue';
import MxStatus from '../MxStatus.vue';

// One of the member's requests, with how far it is and what can be done next.
const props = defineProps({ entry: { type: Object, required: true }, detailsAction: String, searchUrl: String });
const emit = defineEmits(['read', 'details']);

const EPISODES = {
    ready: mark('Ready to watch'), imported: mark('Imported'), refunded: mark('Quota returned'),
    queued: mark('Queued'), pending: mark('Awaiting import'), unknown: mark('Status unavailable'),
};
const OPEN = ['queued', 'processing', 'partial_ready', 'imported'];
const status = computed(() => requestStatus(props.entry.status));
const percent = computed(() => (props.entry.cost > 0 ? Math.round((props.entry.playable / props.entry.cost) * 100) : 0));
const progress = computed(() => t(':ready of :total episodes ready to watch', { ready: props.entry.playable, total: props.entry.cost }));
const hasDetails = computed(() => props.detailsAction === 'details');
</script>

<template>
    <li :id="entry.anchor" :tabindex="entry.anchor ? -1 : undefined" class="entry" :class="{ 'is-ready': ['available', 'partial_ready'].includes(entry.status) }">
        <div class="entry-head">
            <div class="entry-art"><MxPoster :src="entry.poster" :title="entry.title" :width="64" /></div>
            <div class="entry-title">
                <h3>{{ entry.title }}<template v-if="entry.season != null"> · {{ t('Season :number', { number: entry.season }) }}</template></h3>
                <p class="mx-hint">{{ entry.server }}<template v-if="entry.year"> · {{ entry.year }}</template></p>
            </div>
            <div class="entry-status">
                <span v-if="entry.readUrl" class="mx-status is-ok"><Bell :size="14" aria-hidden="true" />{{ t('New') }}</span>
                <MxStatus :status="status.status" :label="status.label" />
            </div>
        </div>

        <div v-if="entry.cost != null" class="entry-progress">
            <template v-if="entry.canVerify">
                <span v-if="entry.season != null">{{ progress }}</span>
                <span v-if="entry.fulfilled > entry.playable" class="mx-hint">{{ t(':count imported and waiting for library confirmation', { count: entry.fulfilled - entry.playable }) }}</span>
                <div v-if="entry.cost > 1" class="mx-meter-track" role="img" :aria-label="progress"><span :style="{ width: percent + '%' }" /></div>
            </template>
            <span v-else-if="entry.fulfilled" class="mx-hint">{{ t(':fulfilled of :cost imported · Check availability on :server', { fulfilled: entry.fulfilled, cost: entry.cost, server: entry.server }) }}</span>
            <span v-if="entry.refund">{{ tc('{1} 1 request returned to your quota|[2,*] :count requests returned to your quota', entry.refund) }}</span>
            <span v-else-if="entry.deadline && OPEN.includes(entry.status) && entry.fulfilled < entry.cost" class="mx-hint">{{ t('Deadline :date', { date: entry.deadline }) }}</span>
        </div>

        <details v-if="entry.episodes?.length" class="entry-episodes">
            <summary>{{ t('Episode status') }}</summary>
            <ul class="mx-list">
                <li v-for="episode in entry.episodes" :key="episode.number">
                    <strong>{{ t('Episode :number', { number: episode.number }) }}</strong><span>{{ t(EPISODES[episode.status] ?? EPISODES.unknown) }}</span>
                </li>
            </ul>
        </details>

        <div v-if="entry.watch || entry.open || entry.readUrl || hasDetails || searchUrl" class="entry-actions">
            <a v-if="entry.watch" class="mx-btn mx-btn-small" :href="entry.watchLink ?? entry.watch" target="_blank" rel="noopener noreferrer">
                <Play :size="14" aria-hidden="true" />{{ t('Watch on :server', { server: entry.server }) }}
            </a>
            <a v-else-if="entry.open" class="mx-btn mx-btn-small" :href="entry.open" target="_blank" rel="noopener noreferrer">{{ t('Open :server', { server: entry.server }) }}</a>
            <button v-if="hasDetails" class="mx-btn mx-btn-small" type="button" :aria-label="t('Details for :title', { title: entry.title })" @click="emit('details', entry)">{{ t('Details') }}</button>
            <Link v-if="searchUrl" class="mx-btn mx-btn-small" :href="searchUrl" :aria-label="t('Search catalogue for :title', { title: entry.title })">{{ t('Search catalogue') }}</Link>
            <button v-if="entry.readUrl" class="mx-btn mx-btn-small" type="button" @click="emit('read', entry)">{{ t('Mark as seen') }}</button>
        </div>
    </li>
</template>

<style scoped>
.entry { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: .45rem .8rem; padding: .7rem .85rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); background: var(--mx-surface); min-width: 0; }
.entry.is-ready { border-inline-start: 4px solid var(--mx-accent); }
.entry:target { border-color: var(--mx-accent); }
.entry-head { display: flex; flex-wrap: wrap; gap: .5rem .75rem; align-items: center; min-width: 0; grid-column: 1; grid-row: 1; }
.entry-art { width: 4rem; flex: 0 0 4rem; }
.entry-title { flex: 1 1 10rem; min-width: 0; }
.entry-title h3, .entry-title p { margin: 0; overflow-wrap: anywhere; }
.entry-status { display: flex; gap: .4rem; flex-wrap: wrap; }
.entry-progress { display: grid; gap: .3rem; grid-column: 1 / -1; }
.entry-progress:empty { display: none; }
.entry-episodes { grid-column: 1 / -1; }
.entry-progress .mx-meter-track { width: min(14rem, 100%); }
.entry-episodes summary { cursor: pointer; min-height: 1.5rem; color: var(--mx-accent-text); font-size: .875rem; }
.entry-actions { display: flex; gap: .4rem; flex-wrap: wrap; justify-content: flex-end; grid-column: 2; grid-row: 1; max-width: 24rem; }
@media (max-width: 680px) { .entry { grid-template-columns: minmax(0, 1fr); } .entry-actions { grid-column: 1; grid-row: auto; justify-content: flex-start; max-width: none; } }
</style>
