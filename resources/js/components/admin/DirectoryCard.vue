<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from 'lucide-vue-next';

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
        <Link v-if="record.manage" class="button secondary manage-link" :href="record.manage" :aria-label="`Manage ${record.name}`">Manage <ArrowUpRight :size="16" aria-hidden="true" /></Link>
    </article>
</template>

<style scoped>
.directory-card { min-width: 0; display: grid; gap: .85rem; padding: 1rem; border: 1px solid var(--cx-line, var(--line)); border-radius: .75rem; }
.card-identity { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; }
.identity-text { display: grid; gap: .25rem; min-width: 0; }
.identity-text strong { font-size: 1rem; }
.identity-text small, .wide-fact span { overflow-wrap: anywhere; }
.card-identity input { flex: none; width: 1.15rem; height: 1.15rem; margin: .2rem; }
.card-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 7rem), 1fr)); gap: .75rem; min-width: 0; }
.card-facts > div { display: grid; justify-items: start; align-content: start; gap: .25rem; min-width: 0; }
.wide-fact { grid-column: 1 / -1; }
.request-summary { display: grid; justify-items: start; gap: .25rem; }
.manage-link { justify-content: center; min-height: 44px; }
</style>
