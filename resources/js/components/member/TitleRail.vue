<script setup>
import { Link } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';
import MxPoster from './MxPoster.vue';

// A row of posters that scrolls sideways. Items: { key?, title, year?, poster?, detail?, percent?, watch?, href? }.
// A title with a watch link opens it in a new tab; one with an href goes to that page; progress shows how far the member is.
// A title with `select` is a button that tells the page which one was chosen.
defineProps({ items: { type: Array, required: true }, label: { type: String, required: true } });
const emit = defineEmits(['select']);

const tag = item => (item.select ? 'button' : item.href ? Link : item.watch ? 'a' : 'div');
const attrs = item => (item.select ? { type: 'button' } : item.href ? { href: item.href } : item.watch ? { href: item.watch, target: '_blank', rel: 'noopener noreferrer' } : {});
</script>

<template>
    <ul class="mx-rail" role="list" :aria-label="label">
        <li v-for="(item, index) in items" :key="item.key ?? `${item.title}-${index}`">
            <component :is="tag(item)" class="mx-title-card" v-bind="attrs(item)" @click="item.select && emit('select', item.select)">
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
/* Leave room for the outer outline and optional theme lift/scale inside the scrollport. */
.mx-rail { margin: 0; padding: 1rem .75rem .5rem; scroll-padding-inline: .75rem; list-style: none; }
</style>
