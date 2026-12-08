<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Users } from 'lucide-vue-next';
import EmptyState from './EmptyState.vue';
import StatusBadge from './StatusBadge.vue';
import PortalPagination from '../PortalPagination.vue';

defineProps({ records: Object });
const states = { active: ['ok', 'Active'], pending: ['warn', 'Pending'], disabled: ['off', 'Disabled'] };
const access = { server_disabled: 'Server disabled', member_disabled: 'Member disabled', expired: 'Access expired' };
</script>

<template>
    <div>
        <EmptyState v-if="!records" title="Member viewing permission required" text="Server account totals and the existing import tools remain available. Linked identities require member viewing permission." :icon="Users" />
        <EmptyState v-else-if="!records.data.length" title="No matching accounts" text="Change the filters or import existing server users." :icon="Users" />
        <template v-else>
            <div class="ms-linked-list">
                <article v-for="account in records.data" :key="account.id" class="ms-linked">
                    <div class="ms-linked-identity"><strong>{{ account.username || 'Remote username not recorded' }}</strong><span>{{ account.member }}</span></div>
                    <div class="ms-linked-state"><StatusBadge :status="states[account.status]?.[0] ?? 'info'" :label="states[account.status]?.[1] ?? 'Unknown'" /><span v-if="access[account.access]">{{ access[account.access] }}</span></div>
                    <Link v-if="account.memberUrl" :href="account.memberUrl" class="cx-btn">View account <ArrowRight :size="15" aria-hidden="true" /></Link>
                </article>
            </div>
            <PortalPagination :records="records" label="Linked server accounts" />
        </template>
    </div>
</template>

<style scoped>
.ms-linked-list { display: grid; gap: .5rem; }
.ms-linked { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; border: 1px solid var(--cx-line); border-radius: .65rem; padding: .8rem; }
.ms-linked-identity { flex: 1 1 12rem; display: grid; gap: .2rem; min-width: 0; overflow-wrap: anywhere; }
.ms-linked-identity span, .ms-linked-state > span:not(.cx-status) { color: var(--cx-muted); font-size: .78rem; }
.ms-linked-state { display: grid; gap: .2rem; flex: 1 1 7rem; }
.ms-linked .cx-btn { min-height: 2.75rem; }
@media (max-width: 520px) { .ms-linked .cx-btn { width: 100%; } }
</style>
