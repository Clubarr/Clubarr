<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, ticket: Object, messages: Object, staff: Array, categories: Object, priorities: Object, statuses: Object, replyUrl: String, updateUrl: String, stateUrl: String });
const page = usePage();
const details = useForm({ category: props.ticket.category, priority: props.ticket.priority, assigned_to: props.ticket.assigned_to ?? '' });
const reply = useForm({ body: '', close: false });
const state = useForm({ close: false });
const thread = computed(() => [...props.messages.data].reverse());

function changeState() {
    state.close = props.ticket.status !== 'closed';
    state.post(props.stateUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="ticket.subject" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div class="ticket-heading">
                <Link class="text-link" :href="urls.adminTickets"><ArrowLeft :size="16" /> Support tickets</Link>
                <h1>{{ ticket.subject }}</h1>
                <p class="muted">{{ [ticket.who, ticket.email, ticket.server].filter(Boolean).join(' · ') }}</p>
            </div>
            <div class="row-actions">
                <span class="pill" :class="{ good: ticket.status === 'answered' }">{{ statuses[ticket.status] ?? ticket.status }}</span>
                <button type="button" class="button secondary" :disabled="state.processing || reply.processing" @click="changeState">{{ ticket.status === 'closed' ? 'Reopen ticket' : 'Close ticket' }}</button>
            </div>
        </header>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <div class="ticket-layout">
            <section class="surface section">
                <h2>Conversation</h2>
                <PortalPagination :records="messages" label="Conversation pages" previous="Newer messages" next="Older messages" />
                <ol class="thread">
                    <li v-for="message in thread" :key="message.id" class="message" :class="{ staff: message.staff }">
                        <header><strong>{{ message.author }}</strong> <span class="muted">{{ [message.time, message.via === 'mail' ? 'Email' : null].filter(Boolean).join(' · ') }}</span></header>
                        <p>{{ message.body }}</p>
                    </li>
                </ol>
                <form class="settings-form" @submit.prevent="reply.post(replyUrl, { preserveScroll: true, onSuccess: () => reply.reset() })">
                    <label>Your reply<textarea v-model.trim="reply.body" rows="5" maxlength="8000" required></textarea></label>
                    <label class="checkbox-label"><input v-model="reply.close" type="checkbox"> Close after replying</label>
                    <p v-if="reply.errors.body" class="errors" role="alert">{{ reply.errors.body }}</p>
                    <button class="button primary" :disabled="reply.processing || state.processing">Send reply</button>
                </form>
            </section>
            <section class="surface section">
                <h2>Ticket details</h2>
                <form class="settings-form" @submit.prevent="details.patch(updateUrl, { preserveScroll: true })">
                    <label>Category<select v-model="details.category" aria-label="Category" required><option v-for="(label, value) in categories" :key="value" :value="value">{{ label }}</option></select></label>
                    <label>Priority<select v-model="details.priority" aria-label="Priority" required><option v-for="(label, value) in priorities" :key="value" :value="value">{{ label }}</option></select></label>
                    <label>Assigned to<select v-model="details.assigned_to" aria-label="Assigned to"><option value="">Unassigned</option><option v-for="person in staff" :key="person.id" :value="person.id">{{ person.name }}</option></select></label>
                    <ul v-if="details.hasErrors" class="errors" role="alert"><li v-for="(error, name) in details.errors" :key="name">{{ error }}</li></ul>
                    <button class="button secondary" :disabled="details.processing">Save ticket details</button>
                </form>
                <Link v-if="ticket.personUrl" class="text-link person-link" :href="ticket.personUrl">{{ ticket.personLabel }}</Link>
            </section>
        </div>
    </AppShell>
</template>

<style scoped>
.ticket-heading { overflow-wrap: anywhere; min-width: 0; }
.ticket-layout { display: grid; grid-template-columns: minmax(0, 2fr) minmax(13rem, 1fr); align-items: start; gap: 1rem; }
.thread { list-style: none; padding: 0; margin: 0 0 1.25rem; display: grid; gap: .75rem; }
.message { background: var(--base); border-radius: .65rem; padding: .85rem; overflow-wrap: anywhere; }
.message.staff { border-inline-start: .2rem solid var(--accent); }
.message header { display: flex; gap: .25rem .75rem; flex-wrap: wrap; margin-bottom: .35rem; }
.message p { white-space: pre-wrap; margin: 0; }
.person-link { margin-top: 1rem; }
@media (max-width: 60rem) { .ticket-layout { grid-template-columns: minmax(0, 1fr); } }
</style>
