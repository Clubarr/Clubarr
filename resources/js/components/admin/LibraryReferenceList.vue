<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from 'lucide-vue-next';
import EmptyState from './EmptyState.vue';
import StatusBadge from './StatusBadge.vue';

defineProps({ rows: Array, type: String });
const labels = { active: 'Active', pending: 'Pending', disabled: 'Disabled', template: 'Template', link: 'Outstanding link', awaiting: 'Awaiting approval' };
</script>

<template>
    <EmptyState v-if="rows === null" title="Additional permission required" text="Reference identities are not available to your role." />
    <EmptyState v-else-if="!rows?.length" title="No visible references" text="No matching references are available in this preview." />
    <ul v-else class="ms-reference-list">
        <li v-for="row in rows" :key="row.id">
            <div class="ms-reference-name"><strong>{{ row.name }}</strong><span>{{ row.scope === 'all' ? 'All libraries' : 'Restricted selection' }} · {{ labels[row.status || row.kind] || 'Unknown' }}</span></div>
            <StatusBadge v-if="row.missing" status="warn" :label="row.missing + ' missing selections'" />
            <Link v-if="row.url" :href="row.url" class="cx-btn">{{ type === 'account' ? 'View account' : 'View invitation' }} <ArrowRight :size="15" aria-hidden="true" /></Link>
        </li>
    </ul>
</template>

<style scoped>
.ms-reference-list { display: grid; gap: .5rem; list-style: none; padding: 0; margin: 0; }
.ms-reference-list li { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; padding: .7rem; border: 1px solid var(--cx-line); border-radius: .55rem; }
.ms-reference-name { display: grid; gap: .2rem; flex: 1 1 10rem; min-width: 0; overflow-wrap: anywhere; }
.ms-reference-name span { color: var(--cx-muted); font-size: .78rem; }
</style>
