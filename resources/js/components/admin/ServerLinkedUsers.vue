<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Users } from '../../../theme/icons.js';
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
                    <Link v-if="account.memberUrl" :href="account.memberUrl" class="cx-btn">View account <ArrowRight data-icon-role="inline" aria-hidden="true" /></Link>
                </article>
            </div>
            <PortalPagination :records="records" label="Linked server accounts" />
        </template>
    </div>
</template>

<style scoped src="../../../theme/components/admin/ServerLinkedUsers.css"></style>
