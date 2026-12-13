<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '../../../theme/icons.js';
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
            <Link v-if="row.url" :href="row.url" class="cx-btn">{{ type === 'account' ? 'View account' : 'View invitation' }} <ArrowRight data-icon-role="inline" aria-hidden="true" /></Link>
        </li>
    </ul>
</template>

<style scoped src="../../../theme/components/admin/LibraryReferenceList.css"></style>
