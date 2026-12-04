<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, MessageSquarePlus } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import NavBadge from '../components/NavBadge.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, guides: Array, tickets: Array, ticketPages: Object,
    categories: Object, servers: Array, reportServer: Number, storeUrl: String, focusedTicket: Number, onlyUnread: Boolean });
const page = usePage();
const editor = ref(null);
const report = useForm({ category: props.reportServer ? 'account' : 'playback', server: props.reportServer ?? null, subject: '', body: '' });
const selectedTicket = ref(null);
const response = useForm({ body: '' });
const close = useForm({});
const readError = ref('');
const markPending = new Set();
onMounted(() => { if (props.reportServer) editor.value.showModal(); });

function send() {
    report.post(props.storeUrl, { onSuccess: () => { report.reset(); editor.value.close(); } });
}

function answer(ticket) {
    selectedTicket.value = ticket.id;
    response.resetAndClearErrors();
}

function reply(ticket) {
    response.post(ticket.replyUrl, { preserveScroll: true, onSuccess: () => { response.reset(); selectedTicket.value = null; } });
}

function markRead(ticket, event) {
    if (!event.currentTarget.open || !ticket.unread || markPending.has(ticket.id) || props.onlyUnread) return;
    markPending.add(ticket.id);
    readError.value = '';
    router.post(ticket.readUrl, { through: ticket.latestMessage }, {
        preserveScroll: true,
        onHttpException: markFailed,
        onNetworkError: markFailed,
        onFinish: () => markPending.delete(ticket.id),
    });
}

function markFailed() {
    readError.value = 'Could not mark the conversation as read. Close it and open it again to retry.';
    return false;
}

function refreshTickets() {
    readError.value = '';
    const refreshFailed = () => {
        readError.value = 'Could not refresh the conversations. Try again.';
        return false;
    };
    router.reload({ only: ['tickets', 'ticketPages', 'navigationBadges'], onHttpException: refreshFailed, onNetworkError: refreshFailed });
}
</script>

<template>
    <AppShell title="Help" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Help</h1>
            <button type="button" class="button primary" @click="editor.showModal()"><MessageSquarePlus :size="18" /> Write to us</button>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section v-if="guides.length" class="surface section">
            <h2>Guides</h2>
            <details v-for="guide in guides" :key="guide.id" class="help-entry">
                <summary>{{ guide.title }} <span v-if="guide.server" class="muted">· {{ guide.server }}</span></summary>
                <div v-html="guide.html"></div>
                <a v-if="guide.buttonUrl && guide.buttonLabel" class="button secondary" :href="guide.buttonUrl" target="_blank" rel="noopener noreferrer">
                    {{ guide.buttonLabel }} <ArrowUpRight :size="16" />
                </a>
            </details>
        </section>
        <section class="surface section">
            <div class="section-heading">
                <h2>{{ onlyUnread ? 'Unread conversations' : 'Your support conversations' }}</h2>
                <Link v-if="focusedTicket || onlyUnread" :href="urls.help" class="text-link">All conversations</Link>
                <button class="button secondary" type="button" @click="refreshTickets">Refresh conversations</button>
            </div>
            <p v-if="readError" class="request-error" role="alert">{{ readError }}</p>
            <p v-if="!tickets.length" class="muted">No conversations yet.</p>
            <Link v-if="onlyUnread" v-for="ticket in tickets" :key="ticket.id" :href="ticket.url" class="help-entry unread-ticket">
                {{ ticket.subject }} <NavBadge :count="ticket.unread" label="unread messages" />
            </Link>
            <details v-else v-for="ticket in tickets" :key="ticket.id" :open="ticket.id === focusedTicket || undefined" class="help-entry" @toggle="markRead(ticket, $event)">
                <summary>{{ ticket.subject }} <span class="pill">{{ ticket.status }}</span> <NavBadge :count="ticket.unread" label="unread messages" /></summary>
                <p class="muted">{{ [ticket.category, ticket.date, ticket.server].filter(Boolean).join(' · ') }}</p>
                <ol class="lines">
                    <li v-for="message in ticket.messages" :key="message.id">
                        <div>
                            <strong>{{ message.author }}</strong>
                            <small class="muted">{{ message.date }}<template v-if="message.byMail"> · by mail</template></small>
                            <p class="help-message">{{ message.body }}</p>
                        </div>
                    </li>
                </ol>
                <form v-if="selectedTicket === ticket.id" class="help-reply" @submit.prevent="reply(ticket)">
                    <label>Your answer<textarea v-model.trim="response.body" maxlength="4000" rows="3" required></textarea></label>
                    <p v-if="response.errors.body" class="errors" role="alert">{{ response.errors.body }}</p>
                    <div class="dialog-actions">
                        <button type="button" class="button secondary" @click="selectedTicket = null">Cancel</button>
                        <button class="button primary" :disabled="response.processing">Send</button>
                    </div>
                </form>
                <div v-else class="dialog-actions">
                    <button class="button secondary" type="button" @click="answer(ticket)">Answer</button>
                    <button v-if="!ticket.closed" class="button secondary" type="button" :disabled="close.processing" @click="close.post(ticket.closeUrl, { preserveScroll: true })">Mark as solved</button>
                </div>
            </details>
            <PortalPagination :records="ticketPages" label="Your support pages" />
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="help-report">
            <form @submit.prevent="send">
                <h2 id="help-report">Write to us</h2>
                <label>What is it about?
                    <select v-model="report.category" required>
                        <option v-for="(label, value) in categories" :key="value" :value="value">{{ label }}</option>
                    </select>
                </label>
                <label v-if="servers.length">Server
                    <select v-model="report.server">
                        <option :value="null">Not about one server</option>
                        <option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option>
                    </select>
                </label>
                <label>Subject<input v-model.trim="report.subject" maxlength="150" required></label>
                <label>What happens?<textarea v-model.trim="report.body" maxlength="4000" rows="4" required></textarea></label>
                <ul v-if="report.hasErrors" class="errors" role="alert"><li v-for="(error, field) in report.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="editor.close()">Cancel</button>
                    <button class="button primary" :disabled="report.processing">Send</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.help-entry { padding-block: .9rem; border-top: 1px solid var(--line); }
.unread-ticket { display: flex; justify-content: space-between; gap: .75rem; }
.help-entry summary { cursor: pointer; font-weight: 650; }
.help-entry summary .pill { margin-inline-start: .4rem; }
.help-message { white-space: pre-wrap; overflow-wrap: anywhere; }
.help-reply { display: grid; gap: .75rem; margin-top: 1rem; }
.help-reply label { display: grid; gap: .45rem; font-weight: 650; }
.help-reply textarea { width: 100%; min-height: 7rem; }
</style>
