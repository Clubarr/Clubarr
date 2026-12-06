<script setup>
import { t } from '../../support/i18n.js';
import MxPoster from './MxPoster.vue';

// A row of posters that scrolls sideways. Items: { key?, title, year?, poster?, detail?, percent?, watch? }.
// A title with a watch link opens it; one with progress shows how far the member is.
defineProps({ items: { type: Array, required: true }, label: { type: String, required: true } });
</script>

<template>
    <ul class="mx-rail" role="list" :aria-label="label">
        <li v-for="(item, index) in items" :key="item.key ?? `${item.title}-${index}`">
            <component :is="item.watch ? 'a' : 'div'" class="mx-title-card" :href="item.watch || undefined"
                :target="item.watch ? '_blank' : undefined" :rel="item.watch ? 'noopener noreferrer' : undefined">
                <MxPoster :src="item.poster" :title="item.title" />
                <div v-if="item.percent !== undefined && item.percent !== null" class="mx-progress" role="progressbar"
                    :aria-valuenow="item.percent" aria-valuemin="0" aria-valuemax="100" :aria-label="t(':percent% watched', { percent: item.percent })">
                    <span :style="{ width: `${item.percent}%` }" />
                </div>
                <strong>{{ item.title }}</strong>
                <small v-if="item.detail || item.year">{{ item.detail ?? item.year }}</small>
            </component>
        </li>
    </ul>
</template>

<style scoped>
.mx-rail { margin: 0; padding: 0 0 .5rem; list-style: none; }
</style>
