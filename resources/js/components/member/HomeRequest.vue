<script setup>
import { Link } from '@inertiajs/vue3';
import { Play } from 'lucide-vue-next';
import { computed } from 'vue';
import { t } from '../../support/i18n.js';
import { requestStatus } from '../../support/requestStatus.js';
import MxPoster from './MxPoster.vue';
import MxStatus from './MxStatus.vue';

const props = defineProps({ entry: { type: Object, required: true }, requestsUrl: String });
const detailsUrl = computed(() => props.requestsUrl && (props.requestsUrl + (props.entry.anchor ? '#' + props.entry.anchor : '#history-heading')));
const progress = computed(() => props.entry.canVerify && props.entry.season != null && props.entry.cost > 0
    ? t(':ready of :total episodes ready to watch', { ready: props.entry.playable, total: props.entry.cost }) : null);
</script>

<template>
    <li class="home-request">
        <MxPoster :src="entry.poster" :title="entry.title" :width="64" />
        <div class="home-request-info">
            <Link v-if="detailsUrl" :href="detailsUrl" class="home-request-title">{{ entry.title }}</Link>
            <strong v-else class="home-request-title">{{ entry.title }}</strong>
            <span v-if="entry.year || entry.server || entry.season != null" class="mx-muted mx-small">{{ [entry.year, entry.season != null ? t('Season :number', { number: entry.season }) : null, entry.server].filter(Boolean).join(' · ') }}</span>
            <MxStatus v-bind="requestStatus(entry.status)" />
            <span v-if="progress" class="mx-muted mx-small">{{ progress }}</span>
            <a v-if="entry.watch" class="mx-btn mx-btn-small" :href="entry.watchLink ?? entry.watch" target="_blank" rel="noopener noreferrer"><Play :size="14" aria-hidden="true" />{{ t('Watch') }}</a>
        </div>
    </li>
</template>

<style scoped>
.home-request { display: grid; grid-template-columns: 4rem minmax(0, 1fr); align-items: start; gap: .75rem; min-width: 0; padding: .8rem 0; border-top: 1px solid var(--mx-line); }
.home-request:first-child { border-top: 0; }
.home-request-info { display: grid; justify-items: start; gap: .3rem; min-width: 0; }
.home-request-title { font-weight: 650; color: var(--mx-text); overflow-wrap: anywhere; text-decoration: none; }
a.home-request-title:hover { text-decoration: underline; }
.home-request-info .mx-status { white-space: normal; }
.home-request-info .mx-btn { margin-top: .15rem; }
</style>
