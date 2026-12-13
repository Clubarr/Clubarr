<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from '../../../theme/icons.js';

defineProps({ record: { type: Object, required: true }, stateLabel: String, showRequests: Boolean, showExpiry: Boolean, bulk: Boolean, selected: Boolean });
const emit = defineEmits(['toggle']);
const requestStates = { off: 'Off', inactive: 'Access inactive', blocked: 'Needs setup', exhausted: 'Quota used', ready: 'Ready' };
</script>

<template>
    <article class="directory-card">
        <header class="card-identity">
            <div class="identity-text">
                <strong>{{ record.name }}<span v-if="record.isSelf"> (you)</span></strong>
                <small v-if="record.detail">{{ record.detail }}</small>
                <small v-if="record.isAdmin">Administrator</small>
            </div>
            <input v-if="bulk && !record.isAdmin" type="checkbox" :checked="selected" :aria-label="`Select ${record.name}`" @change="emit('toggle', record.id, $event.target.checked)">
        </header>
        <div class="card-facts">
            <div>
                <small class="muted">{{ stateLabel }}</small>
                <span class="pill" :class="{ good: record.good }">{{ record.state }}</span>
            </div>
            <div v-if="showRequests && record.requests">
                <small class="muted">Requests</small>
                <Link class="text-link request-summary" :href="record.manage + '#request-access'">
                    <span class="pill" :class="{ good: record.requests.state === 'ready' }">{{ requestStates[record.requests.state] }}</span>
                    <small v-if="['ready', 'exhausted'].includes(record.requests.state)">{{ record.requests.limit === null ? 'Unlimited' : `${record.requests.remaining} of ${record.requests.limit} left` }}</small>
                    <span class="sr-only">Request access for {{ record.name }}</span>
                </Link>
            </div>
            <div v-if="showExpiry" class="wide-fact">
                <small class="muted">Access ends</small><span>{{ record.ends ?? 'No end date' }}</span>
            </div>
            <div v-if="record.servers?.length" class="wide-fact"><small class="muted">Servers</small><span>{{ record.servers.join(', ') }}</span></div>
            <div v-if="record.groups?.length" class="wide-fact"><small class="muted">Groups</small><span>{{ record.groups.join(', ') }}</span></div>
        </div>
        <Link v-if="record.manage" class="button secondary manage-link" :href="record.manage" :aria-label="`Manage ${record.name}`">Manage <ArrowUpRight data-icon-role="action" aria-hidden="true" /></Link>
    </article>
</template>

<style scoped src="../../../theme/components/admin/DirectoryCard.css"></style>
