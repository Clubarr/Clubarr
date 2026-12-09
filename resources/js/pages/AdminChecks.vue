<script setup>
import { ArrowUpRight, CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, rows: Array });
const levels = { bad: { label: 'Problem', icon: CircleAlert }, warn: { label: 'Warning', icon: TriangleAlert },
    todo: { label: 'Needs action', icon: Info }, info: { label: 'Info', icon: Info }, ok: { label: 'OK', icon: CircleCheck } };
</script>

<template>
    <AppShell title="Checks" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>Checks</h1>
        <section v-for="row in rows" :key="row.title" class="surface section check-row">
            <div>
                <span class="pill" :class="{ good: row.level === 'ok' }"><component :is="levels[row.level]?.icon" :size="16" /> {{ levels[row.level]?.label }}</span>
                <h2>{{ row.title }}</h2>
                <p class="muted">{{ row.detail }}</p>
            </div>
            <a v-if="row.url" class="text-link" :aria-label="'Open ' + row.title" :href="row.url">Open <ArrowUpRight :size="16" /></a>
        </section>
    </AppShell>
</template>

<style scoped>
.check-row { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .6rem 1rem; overflow-wrap: anywhere; }
.check-row h2 { margin: .45rem 0 .25rem; }
.check-row p { margin: 0; }
</style>
