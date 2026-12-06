<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, LifeBuoy, MessageSquarePlus, RefreshCw } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxPagination from '../components/member/MxPagination.vue';
import MxSection from '../components/member/MxSection.vue';
import { t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, guides: Array, tickets: Array, ticketPages: Object,
    categories: Object, servers: Array, reportServer: Number, storeUrl: String, focusedTicket: Number, onlyUnread: Boolean });
const page = usePage();
const writing = ref(false);
const report = useForm({ category: props.reportServer ? 'account' : 'playback', server: props.reportServer ?? null, subject: '', body: '' });
const selectedTicket = ref(null);
const response = useForm({ body: '' });
const close = useForm({});
const readError = ref('');
const markPending = new Set();
onMounted(() => { if (props.reportServer) writing.value = true; });

function send() {
    report.post(props.storeUrl, { onSuccess: () => { report.reset(); writing.value = false; } });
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
    readError.value = t('Could not mark the conversation as read. Close it and open it again to retry.');
    return false;
}

function refreshTickets() {
    readError.value = '';
    const refreshFailed = () => {
        readError.value = t('Could not refresh the conversations. Try again.');
        return false;
    };
    router.reload({ only: ['tickets', 'ticketPages', 'navigationBadges'], onHttpException: refreshFailed, onNetworkError: refreshFailed });
}
const unread = count => tc('{1} :count unread message|[2,*] :count unread messages', count);
</script>

<template>
    <AppShell :title="t('Help')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('Help') }}</h1>
                <p>{{ t('Find a guide, or write to the people who run the club.') }}</p>
            </div>
            <div class="mx-head-actions"><button type="button" class="mx-btn mx-btn-primary" @click="writing = true"><MessageSquarePlus :size="18" aria-hidden="true" />{{ t('Write to us') }}</button></div>
        </header>
        <MxNotice v-if="page.flash.notice" tone="ok" :title="page.flash.notice" role="status" />

        <div class="mx-split">
            <MxSection :title="onlyUnread ? t('Unread conversations') : t('Your support conversations')">
                <template #actions>
                    <div class="help-tools">
                        <Link v-if="focusedTicket || onlyUnread" :href="urls.help" class="mx-link">{{ t('All conversations') }}</Link>
                        <button class="mx-btn mx-btn-small" type="button" @click="refreshTickets"><RefreshCw :size="15" aria-hidden="true" />{{ t('Refresh conversations') }}</button>
                    </div>
                </template>
                <MxNotice v-if="readError" tone="fail" :title="readError" />
                <MxEmpty v-if="!tickets.length" :icon="LifeBuoy" :title="t('No conversations yet.')" :body="t('When you write to us, the conversation shows up here with our answers.')">
                    <button type="button" class="mx-btn mx-btn-primary" @click="writing = true">{{ t('Write to us') }}</button>
                </MxEmpty>
                <div v-else class="help-list">
                    <template v-if="onlyUnread">
                        <Link v-for="ticket in tickets" :key="ticket.id" :href="ticket.url" class="mx-card help-unread">
                            <strong>{{ ticket.subject }}</strong>
                            <span v-if="ticket.unread > 0" class="mx-count">{{ ticket.unread }}<span class="mx-sr"> {{ unread(ticket.unread) }}</span></span>
                        </Link>
                    </template>
                    <template v-else>
                        <details v-for="ticket in tickets" :key="ticket.id" :open="ticket.id === focusedTicket || undefined" class="mx-card help-entry" @toggle="markRead(ticket, $event)">
                            <summary>
                                <strong class="help-subject">{{ ticket.subject }}</strong>
                                <span class="mx-status is-off">{{ ticket.status }}</span>
                                <span v-if="ticket.unread > 0" class="mx-count">{{ ticket.unread }}<span class="mx-sr"> {{ unread(ticket.unread) }}</span></span>
                            </summary>
                            <div class="help-open">
                                <p class="mx-muted mx-small">{{ [ticket.category, ticket.date, ticket.server].filter(Boolean).join(' · ') }}</p>
                                <ol class="help-thread">
                                    <li v-for="message in ticket.messages" :key="message.id">
                                        <span><strong>{{ message.author }}</strong> <small class="mx-muted">{{ message.date }}<template v-if="message.byMail"> · {{ t('by mail') }}</template></small></span>
                                        <p class="help-message">{{ message.body }}</p>
                                    </li>
                                </ol>
                                <form v-if="selectedTicket === ticket.id" class="mx-form help-reply" @submit.prevent="reply(ticket)">
                                    <label class="mx-field"><span>{{ t('Your answer') }}</span><textarea v-model.trim="response.body" maxlength="4000" rows="3" required :aria-invalid="response.errors.body ? 'true' : undefined"></textarea></label>
                                    <p v-if="response.errors.body" class="mx-error" role="alert">{{ response.errors.body }}</p>
                                    <div class="help-row">
                                        <button class="mx-btn mx-btn-primary" :disabled="response.processing">{{ t('Send') }}</button>
                                        <button type="button" class="mx-btn" @click="selectedTicket = null">{{ t('Cancel') }}</button>
                                    </div>
                                </form>
                                <div v-else class="help-row">
                                    <button class="mx-btn" type="button" @click="answer(ticket)">{{ t('Answer') }}</button>
                                    <button v-if="!ticket.closed" class="mx-btn" type="button" :disabled="close.processing" @click="close.post(ticket.closeUrl, { preserveScroll: true })">{{ t('Mark as solved') }}</button>
                                </div>
                            </div>
                        </details>
                    </template>
                </div>
                <MxPagination :records="ticketPages" :label="t('Your support pages')" />
            </MxSection>

            <MxSection v-if="guides.length" :title="t('Guides')" :intro="t('Short answers from the club.')">
                <div class="help-list">
                    <details v-for="guide in guides" :key="guide.id" class="mx-card help-entry">
                        <summary><strong class="help-subject">{{ guide.title }}</strong><span v-if="guide.server" class="mx-muted mx-small">{{ guide.server }}</span></summary>
                        <div class="help-open">
                            <div class="help-guide" v-html="guide.html"></div>
                            <a v-if="guide.buttonUrl && guide.buttonLabel" class="mx-btn" :href="guide.buttonUrl" target="_blank" rel="noopener noreferrer">
                                {{ guide.buttonLabel }} <ArrowUpRight :size="16" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span>
                            </a>
                        </div>
                    </details>
                </div>
            </MxSection>
        </div>

        <MxDialog :open="writing" :title="t('Write to us')" @close="writing = false">
            <form id="help-form" class="mx-form help-form" @submit.prevent="send">
                <label class="mx-field"><span>{{ t('What is it about?') }}</span>
                    <select v-model="report.category" required>
                        <option v-for="(label, value) in categories" :key="value" :value="value">{{ label }}</option>
                    </select>
                </label>
                <label v-if="servers.length" class="mx-field"><span>{{ t('Server') }}</span>
                    <select v-model="report.server">
                        <option :value="null">{{ t('Not about one server') }}</option>
                        <option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option>
                    </select>
                </label>
                <label class="mx-field"><span>{{ t('Subject') }}</span><input v-model.trim="report.subject" class="mx-input" maxlength="150" required></label>
                <label class="mx-field"><span>{{ t('What happens?') }}</span><textarea v-model.trim="report.body" maxlength="4000" rows="4" required></textarea></label>
                <ul v-if="report.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in report.errors" :key="field">{{ error }}</li></ul>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="writing = false">{{ t('Cancel') }}</button>
                <button class="mx-btn mx-btn-primary" type="submit" form="help-form" :disabled="report.processing">{{ t('Send') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped>
.help-tools { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
.help-tools .mx-btn-small { min-height: 2.75rem; }
.help-list { display: grid; gap: .75rem; }
.help-entry { padding: 0; }
.help-entry summary { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem .75rem; min-height: 2.75rem; padding: .75rem 1.1rem; cursor: pointer; list-style: none; }
.help-entry summary::-webkit-details-marker { display: none; }
.help-entry summary::after { content: "+"; margin-left: auto; color: var(--mx-muted); font-size: 1.25rem; line-height: 1; }
.help-entry[open] summary::after { content: "−"; }
.help-subject { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.help-open { display: grid; gap: 1rem; padding: 0 1.1rem 1.1rem; }
.help-open p { margin: 0; }
.help-thread { display: grid; gap: .9rem; margin: 0; padding: 0; list-style: none; }
.help-thread li { display: grid; gap: .15rem; padding-left: .9rem; border-left: 2px solid var(--mx-line); }
.help-message { white-space: pre-wrap; overflow-wrap: anywhere; }
.help-row { display: flex; flex-wrap: wrap; gap: .5rem; }
.help-reply { max-width: none; }
.help-guide { overflow-wrap: anywhere; }
.help-guide :deep(a) { color: var(--mx-accent-text); text-decoration: underline; }
.help-guide :deep(p), .help-guide :deep(ul), .help-guide :deep(ol) { margin: 0 0 .75rem; }
.help-unread { display: flex; align-items: center; justify-content: space-between; gap: .75rem; min-height: 3.25rem; text-decoration: none; }
.help-form { max-width: none; }
</style>
