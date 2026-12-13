<script setup>
import { ArrowUpRight, CircleAlert, CircleCheck, Info, TriangleAlert } from '../../theme/icons.js';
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
                <span class="pill" :class="{ good: row.level === 'ok' }"><component :is="levels[row.level]?.icon" data-icon-role="action" /> {{ levels[row.level]?.label }}</span>
                <h2>{{ row.title }}</h2>
                <p class="muted">{{ row.detail }}</p>
            </div>
            <a v-if="row.url" class="text-link" :aria-label="'Open ' + row.title" :href="row.url">Open <ArrowUpRight data-icon-role="action" /></a>
        </section>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminChecks.css"></style>
