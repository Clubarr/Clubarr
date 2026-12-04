<script setup>
import { Bell, Play } from 'lucide-vue-next';
import { computed } from 'vue';
import { requestStates } from '../support/requestStates.js';

const props = defineProps({ entry: Object });
defineEmits(['read']);

const episodeStates = {
    ready: 'Ready to watch', imported: 'Imported', refunded: 'Quota returned',
    queued: 'Queued', pending: 'Awaiting import', unknown: 'Status unavailable',
};
const open = ['queued', 'processing', 'partial_ready', 'imported'];
const good = computed(() => ['available', 'partial_ready'].includes(props.entry.status));
const percent = computed(() => (props.entry.cost > 0 ? Math.round((props.entry.playable / props.entry.cost) * 100) : 0));
</script>

<template>
    <li :id="entry.anchor" :tabindex="entry.anchor ? -1 : undefined" :class="{ 'is-ready': good }">
        <div class="head">
            <div>
                <h3>{{ entry.title }}<template v-if="entry.season != null"> · Season {{ entry.season }}</template></h3>
                <p class="muted">{{ entry.server }}</p>
            </div>
            <div class="inline actions">
                <span v-if="entry.readUrl" class="pill good"><Bell :size="14" /> New</span>
                <span class="pill" :class="{ good }">{{ requestStates[entry.status] ?? entry.status }}</span>
            </div>
        </div>

        <div v-if="entry.cost != null" class="progress">
            <template v-if="entry.canVerify">
                <span v-if="entry.season != null">{{ entry.playable }} of {{ entry.cost }} episodes ready to watch</span>
                <span v-if="entry.fulfilled > entry.playable" class="muted">
                    {{ entry.fulfilled - entry.playable }} imported and waiting for library confirmation
                </span>
                <span v-if="entry.cost > 1" class="meter" role="img"
                    :aria-label="`${entry.playable} of ${entry.cost} episodes ready to watch`">
                    <i :style="{ width: percent + '%' }"></i>
                </span>
            </template>
            <span v-else-if="entry.fulfilled" class="muted">
                {{ entry.fulfilled }} of {{ entry.cost }} imported · Check availability on {{ entry.server }}
            </span>
            <span v-if="entry.refund">
                {{ entry.refund }} {{ entry.refund === 1 ? 'request' : 'requests' }} returned to your quota
            </span>
            <span v-else-if="entry.deadline && open.includes(entry.status) && entry.fulfilled < entry.cost" class="muted">
                Deadline {{ entry.deadline }}
            </span>
        </div>

        <details v-if="entry.episodes?.length" class="episodes">
            <summary>Episode status</summary>
            <ul class="lines">
                <li v-for="episode in entry.episodes" :key="episode.number">
                    <strong>Episode {{ episode.number }}</strong><span>{{ episodeStates[episode.status] }}</span>
                </li>
            </ul>
        </details>

        <div v-if="entry.watch || entry.open || entry.readUrl" class="inline">
            <a v-if="entry.watch" class="button secondary" :href="entry.watchLink ?? entry.watch" target="_blank" rel="noopener noreferrer">
                <Play :size="16" /> Watch on {{ entry.server }}
            </a>
            <a v-else-if="entry.open" class="button secondary" :href="entry.open" target="_blank" rel="noopener noreferrer">
                Open {{ entry.server }}
            </a>
            <button v-if="entry.readUrl" class="button secondary" type="button" @click="$emit('read', entry)">Mark as seen</button>
        </div>
    </li>
</template>

<style scoped>
li {
    display: grid; gap: .65rem; position: relative; overflow: hidden;
    border: 1px solid var(--line); border-radius: .85rem; padding: .9rem;
    transition: border-color .24s ease;
}
li::before { content: ""; position: absolute; inset-inline-start: 0; inset-block: 0; width: 2px; background: transparent; }
li.is-ready::before { background: var(--accent); }
li:hover { border-color: color-mix(in srgb, var(--accent) 26%, var(--line)); }
li:target { border-color: var(--accent); }
.head { display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: start; justify-content: space-between; }
.head h3, .head p { margin: 0; overflow-wrap: anywhere; }
.actions .pill { display: inline-flex; align-items: center; gap: .3rem; }
.progress { display: grid; gap: .3rem; }
.meter { display: block; width: min(14rem, 100%); height: 4px; border-radius: 99px; background: color-mix(in srgb, var(--base), white 9%); overflow: hidden; }
.meter i { display: block; height: 100%; border-radius: 99px; background: var(--accent); transition: width .9s cubic-bezier(.16, 1, .3, 1); }
.episodes summary { cursor: pointer; color: var(--accent); font-size: .88rem; }

@media (prefers-reduced-motion: reduce) {
    li, .meter i { transition: none; }
}
</style>
