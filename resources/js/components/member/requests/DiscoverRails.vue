<script setup>
import { Deferred } from '@inertiajs/vue3';
import { catalogueAction } from '../../../support/requestAvailability.js';
import { mark, t, tc } from '../../../support/i18n.js';
import MxSection from '../MxSection.vue';
import MxSkeleton from '../MxSkeleton.vue';
import TitleRail from '../TitleRail.vue';

// Popular and coming titles. Choosing a popular title opens its details; one that cannot be
// looked up by number (a series of the club's own library) searches for it instead.
const props = defineProps({ discover: Object, catalogueContext: { type: Object, default: () => ({ enabled: true, direct: false }) }, searchLink: { type: Function, required: true } });
const emit = defineEmits(['open']);
const STATE_WORDS = { available: mark('On the server'), partial: mark('Partly available'), processing: mark('Coming'), requested: mark('Requested') };

const popular = item => ({
    key: `${item.type}-${item.idKind ?? 'unknown'}-${item.tmdb}`, title: item.title, poster: item.poster, year: item.year,
    ...(catalogueAction(item, props.catalogueContext) === 'details' ? { select: item } : catalogueAction(item, props.catalogueContext) === 'search' ? { href: props.searchLink(item) } : {}),
    detail: item.members ? tc('{1} :count member asked|[2,*] :count members asked', item.members) : (STATE_WORDS[item.state] ? t(STATE_WORDS[item.state]) : item.year),
});
</script>

<template>
    <Deferred data="discover">
        <template #fallback><MxSkeleton :posters="6" :label="t('Loading popular titles…')" /></template>
        <MxSection v-if="discover?.popular.items.length" id="discover-popular" :title="discover.popular.source === 'seerr' ? t('Popular right now') : t('Popular in the club')"
            :intro="discover.popular.source === 'seerr' ? t('Choose a title to see if it is here already, or to request it.') : t('What members asked for in the last :days days. Choose one to see where it stands.', { days: 90 })">
            <TitleRail :label="t('Popular titles')" :items="discover.popular.items.map(popular)" @select="emit('open', $event)" />
        </MxSection>
        <MxSection v-if="discover?.upcoming.length" id="discover-upcoming" :title="t('Coming soon')" :intro="t('Already on the way to the servers in the next two weeks: no need to request these.')">
            <TitleRail :label="t('Coming soon')" :items="discover.upcoming.map(item => ({ ...item, detail: [item.date, item.detail].filter(Boolean).join(' · ') }))" />
        </MxSection>
    </Deferred>
</template>
