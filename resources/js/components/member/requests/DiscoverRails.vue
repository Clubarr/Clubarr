<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { catalogueAction } from '../../../support/requestAvailability.js';
import { discoverKey, discoverTitles } from '../../../support/discover.js';
import { mark, t, tc } from '../../../support/i18n.js';
import MxSection from '../MxSection.vue';
import MxSkeleton from '../MxSkeleton.vue';
import MxPoster from '../MxPoster.vue';
import MxEmpty from '../MxEmpty.vue';
import TitleRail from '../TitleRail.vue';

const props = defineProps({ discover: Object, catalogueContext: { type: Object, default: () => ({ enabled: true, direct: false }) }, searchLink: { type: Function, required: true } });
const emit = defineEmits(['open']);
const filter = ref('all');
const layout = ref('grid');
const filters = computed(() => [['all', t('All titles')], ['movie', t('Films')], ['tv', t('Series')]]);
const STATE_WORDS = { available: mark('On the server'), partial: mark('Partly available'), processing: mark('Coming'), requested: mark('Requested') };
const titles = computed(() => discoverTitles(props.discover?.popular?.items, filter.value));
const popular = item => {
    const action = catalogueAction(item, props.catalogueContext);
    return {
        key: discoverKey(item), title: item.title, poster: item.poster, year: item.year,
        ...(action === 'details' ? { select: item } : action === 'search' ? { href: props.searchLink(item) } : {}),
        detail: [item.type === 'tv' ? t('Series') : t('Film'), item.year,
            item.members ? tc('{1} :count member asked|[2,*] :count members asked', item.members) : (STATE_WORDS[item.state] ? t(STATE_WORDS[item.state]) : null)].filter(Boolean).join(' · '),
    };
};
const cards = computed(() => titles.value.map(popular));
const featured = computed(() => cards.value.find(item => item.poster && (item.select || item.href)) ?? null);
</script>

<template>
    <Deferred data="discover">
        <template #fallback><MxSkeleton :posters="6" :label="t('Loading popular titles…')" /></template>
        <MxSection v-if="discover?.popular.items.length" id="discover-popular" :title="discover.popular.source === 'seerr' ? t('Popular right now') : t('Popular in the club')"
            :intro="discover.popular.source === 'seerr' ? t('Choose a title to see if it is here already, or to request it.') : t('What members asked for in the last :days days. Choose one to see where it stands.', { days: 90 })">
            <div class="discover-toolbar">
                <div class="discover-buttons" role="group" :aria-label="t('Content type')">
                    <button v-for="[value, label] in filters" :key="value" class="mx-btn mx-btn-small" :class="{ 'mx-btn-primary': filter === value }" type="button" :aria-pressed="filter === value" @click="filter = value">{{ label }}</button>
                </div>
                <div class="discover-buttons" role="group" :aria-label="t('Catalogue layout')">
                    <button v-for="value in ['grid', 'rail']" :key="value" type="button" class="mx-btn mx-btn-small" :class="{ 'mx-btn-primary': layout === value }" :aria-pressed="layout === value" @click="layout = value">{{ value === 'grid' ? t('Grid view') : t('Row view') }}</button>
                </div>
            </div>
            <article v-if="featured" class="mx-card discover-feature">
                <MxPoster :key="featured.key" :src="featured.poster" :title="featured.title" :width="160" />
                <div class="discover-feature-content">
                    <p class="mx-hint">{{ t('Featured from popular titles') }}</p>
                    <h3>{{ featured.title }}</h3>
                    <p class="mx-hint">{{ featured.detail }}</p>
                    <button v-if="featured.select" type="button" class="mx-btn mx-btn-primary" @click="emit('open', featured.select)">{{ t('Details') }}</button>
                    <Link v-else-if="featured.href" class="mx-btn mx-btn-primary" :href="featured.href">{{ t('Search') }}</Link>
                </div>
            </article>
            <p class="mx-hint" role="status">{{ tc('{1} :count title|[0,*] :count titles', cards.length) }}</p>
            <MxEmpty v-if="!cards.length" :title="t('No matching titles.')" :body="t('Choose another content type.')" />
            <TitleRail v-else :class="{ 'discover-grid': layout === 'grid' }" :label="t('Popular titles')" :items="cards" @select="emit('open', $event)" />
        </MxSection>
        <MxEmpty v-else-if="discover" :title="t('No popular titles to show')" :body="t('You can still search the catalogue.')" />
        <MxSection v-if="discover?.upcoming.length" id="discover-upcoming" :title="t('Coming soon')" :intro="t('Already on the way to the servers in the next two weeks: no need to request these.')">
            <TitleRail :label="t('Coming soon')" :items="discover.upcoming.map(item => ({ ...item, detail: [item.date, item.detail].filter(Boolean).join(' · ') }))" />
        </MxSection>
    </Deferred>
</template>

<style scoped>
.discover-toolbar, .discover-buttons { display: flex; flex-wrap: wrap; gap: .45rem; align-items: center; }
.discover-toolbar { justify-content: space-between; margin-bottom: .75rem; }
.discover-feature { display: grid; grid-template-columns: minmax(0, 9rem) minmax(0, 1fr); align-items: center; gap: 1rem; margin-bottom: 1rem; }
.discover-feature-content { display: grid; gap: .55rem; min-width: 0; justify-items: start; overflow-wrap: anywhere; }
.discover-feature h3 { font-size: clamp(1.2rem, 3vw, 2rem); margin: 0; }
.discover-feature p { margin: 0; }
.discover-grid { display: grid; grid-auto-flow: row; grid-auto-columns: minmax(0, 1fr); align-items: start; scroll-snap-type: none; grid-template-columns: repeat(auto-fill, minmax(min(100%, 8rem), 1fr)); gap: .8rem; overflow: visible; }
.discover-grid :deep(li) { min-width: 0; width: auto; }
.discover-grid :deep(.mx-title-card) { width: 100%; min-width: 0; align-content: start; }
.discover-grid :deep(.mx-poster) { width: 100%; min-width: 0; aspect-ratio: 2 / 3; }
.discover-grid :deep(.mx-poster img) { width: 100%; height: 100%; object-fit: cover; }
@media (max-width: 600px) { .discover-feature { grid-template-columns: minmax(0, 6rem) minmax(0, 1fr); gap: .7rem; } .discover-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
