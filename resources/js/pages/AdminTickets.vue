<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, Search } from 'lucide-vue-next';
import { reactive, watch } from 'vue';
import AdminSupportNav from '../components/AdminSupportNav.vue';
import AppShell from '../components/AppShell.vue';
import NavBadge from '../components/NavBadge.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, tickets: Object, filters: Object, statuses: Object, categories: Object, priorities: Object, staff: Array });
const filters = reactive({ ...props.filters });
watch(() => props.filters, value => Object.assign(filters, value));

function search() {
    router.get(props.urls.adminTickets, { ...filters, mine: filters.mine ? 1 : undefined, assignee: filters.mine ? undefined : filters.assignee }, { preserveState: true, replace: true });
}
</script>

<template>
    <AppShell title="Support tickets" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>Support tickets</h1>
        <AdminSupportNav :urls="urls" :current="current" />
        <section class="surface section">
            <form class="settings-form" @submit.prevent="search">
                <label>Subject<input v-model.trim="filters.search" type="search" maxlength="150"></label>
                <div class="form-grid">
                    <label>Status<select v-model="filters.status" aria-label="Status"><option value="all">All statuses</option><option value="unread">Unread</option><option v-for="(label, value) in statuses" :key="value" :value="value">{{ label }}</option></select></label>
                    <label>Category<select v-model="filters.category" aria-label="Category"><option value="">All categories</option><option v-for="(label, value) in categories" :key="value" :value="value">{{ label }}</option></select></label>
                    <label>Priority<select v-model="filters.priority" aria-label="Priority"><option value="">All priorities</option><option v-for="(label, value) in priorities" :key="value" :value="value">{{ label }}</option></select></label>
                    <label>Assigned to<select v-model="filters.assignee" aria-label="Assigned to" :disabled="filters.mine"><option value="">Anyone</option><option v-for="person in staff" :key="person.id" :value="person.id">{{ person.name }}</option></select></label>
                </div>
                <label class="checkbox-label"><input v-model="filters.mine" type="checkbox"> Only tickets assigned to me</label>
                <button class="button secondary"><Search :size="16" /> Filter tickets</button>
            </form>
            <div v-if="tickets.data.length" class="ticket-list">
                <Link v-for="ticket in tickets.data" :key="ticket.id" :href="ticket.url" class="ticket-row">
                    <div class="ticket-label">
                        <strong>{{ ticket.subject }} <NavBadge :count="ticket.unread" label="unread messages" /></strong>
                        <small class="muted">{{ [ticket.who, ticket.server, categories[ticket.category], ticket.assignee].filter(Boolean).join(' · ') }}</small>
                    </div>
                    <div class="row-actions">
                        <span class="pill" :class="{ good: ticket.status === 'answered' }">{{ statuses[ticket.status] ?? ticket.status }}</span>
                        <span class="pill">{{ priorities[ticket.priority] ?? ticket.priority }}</span>
                        <small v-if="ticket.activity" class="muted">{{ ticket.activity }}</small><ArrowUpRight :size="16" />
                    </div>
                </Link>
            </div>
            <p v-else class="muted empty">No matching tickets.</p>
            <PortalPagination :records="tickets" label="Ticket pages" />
        </section>
    </AppShell>
</template>

<style scoped>
.ticket-list, .empty { margin-top: 1.15rem; }
.ticket-row { display: flex; align-items: center; justify-content: space-between; gap: .65rem 1rem; flex-wrap: wrap; border-top: 1px solid var(--line); padding: .8rem 0; }
.ticket-row:hover strong { color: var(--accent); }
.ticket-label { display: grid; min-width: 0; gap: .25rem; overflow-wrap: anywhere; }
</style>
