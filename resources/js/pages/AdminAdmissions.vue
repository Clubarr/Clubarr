<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import NavBadge from '../components/NavBadge.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, records: Object, statuses: Object, status: String,
    search: String, focused: Boolean, templates: Array, waitingEnabled: Boolean, waitingAutoInvite: Boolean, waitingSettingsUrl: String, queueServers: Array, queueServer: Number });
const page = usePage();
const applications = computed(() => props.current === 'admin-applications');
const title = computed(() => applications.value ? 'Applications' : 'Waiting list');
const target = computed(() => applications.value ? props.urls.adminApplications : props.urls.adminWaitlist);
const status = ref(props.status);
const search = ref(props.search);
const queueServer = ref(props.queueServer ?? '');
const editor = ref(null);
const selected = ref(null);
const action = useForm({ decision: '', template: '', reason: '' });
const removal = useForm({});
const actionLabel = computed(() => ({
    approve: 'Invite applicant', renew: 'Send a replacement link', decline: 'Decline application', waitlist: 'Invite from the waiting list',
    'retry-email': 'Retry invitation email',
})[action.decision]);

watch(() => props.status, value => { status.value = value; });
watch(() => props.search, value => { search.value = value; });

function filter() {
    router.get(target.value, { status: status.value, search: search.value || undefined, server: queueServer.value || undefined }, { preserveState: true, replace: true });
}

function open(record, decision) {
    selected.value = record;
    action.reset();
    action.clearErrors();
    action.decision = decision;
    action.template = props.templates?.some(template => template.id === record.template) ? record.template : '';
    editor.value.showModal();
}

function save() {
    action.post(selected.value.actionUrl, { preserveScroll: true, onSuccess: () => editor.value.close() });
}

function remove(record) {
    const message = applications.value ? 'Delete this application?' : 'Remove this entry from the waiting list?';
    if (window.confirm(message)) removal.delete(record.removeUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>{{ title }}</h1>
        <nav class="row-actions" aria-label="Admissions sections">
            <Link :href="urls.adminApplications" class="button" :class="applications ? 'primary' : 'secondary'" :aria-current="applications ? 'page' : undefined">Applications <NavBadge :count="page.props.navigationBadges?.applications" /></Link>
            <Link :href="urls.adminWaitlist" class="button" :class="applications ? 'secondary' : 'primary'" :aria-current="applications ? undefined : 'page'">Waiting list <NavBadge :count="page.props.navigationBadges?.waitlist" /></Link>
        </nav>
        <div v-if="page.flash.notice" class="surface section" role="status">
            {{ page.flash.notice }}
            <Link v-if="page.flash.admissionInvitation" class="text-link" :href="page.flash.admissionInvitation">Open invitation</Link>
        </div>
        <section class="surface section">
            <div v-if="!applications" class="section-heading">
                <p class="muted">{{ !waitingEnabled ? 'Choose an invitation with media servers to enable the waiting list.' : waitingAutoInvite ? 'Automatic invitations are on.' : 'Automatic invitations are off.' }}</p>
                <Link v-if="waitingSettingsUrl" class="text-link" :href="waitingSettingsUrl">Waiting list settings</Link>
            </div>
            <Link v-if="focused" class="text-link" :href="urls.adminApplications">Show all applications</Link>
            <form v-else class="settings-form" @submit.prevent="filter">
                <div class="form-grid">
                    <label>Name or email<input v-model.trim="search" type="search" maxlength="150"></label>
                    <label v-if="!applications && queueServers?.length">Server<select v-model="queueServer" aria-label="Server"><option value="">All waiting lists</option><option v-for="server in queueServers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label>Status<select v-model="status" aria-label="Status" @change="filter"><option value="all">All statuses</option><option v-for="(label, value) in statuses" :key="value" :value="value">{{ label }}</option></select></label>
                </div>
                <button class="button secondary"><Search :size="16" /> Search</button>
            </form>
            <div v-if="records.data.length" class="admission-list">
                <article v-for="record in records.data" :key="record.id" class="admission-row">
                    <div class="entry">
                        <h2>{{ record.name }}</h2>
                        <p class="muted">{{ record.email }}<template v-if="record.time"> · {{ record.time }}</template></p>
                        <p v-if="record.queue">{{ record.queue }}<template v-if="record.returning"> · Returning member</template><template v-if="record.priority"> · Priority</template></p>
                        <p v-if="record.deliveryFailed" class="request-error">Email delivery failed {{ record.deliveryFailed }}. The place was released.</p>
                        <p v-if="record.emailPending" class="request-error">Invitation email not sent.</p>
                        <p v-if="record.inviteProblem" class="muted">{{ record.inviteProblem }}</p>
                        <p v-if="record.heldUntil">Place reserved until {{ record.heldUntil }}</p>
                        <p v-if="record.package">{{ record.package }}</p>
                        <p v-if="record.servers?.length">Requested servers <strong>{{ record.servers.join(' · ') }}</strong></p>
                        <p v-if="record.message" class="entry-text">{{ record.message }}</p>
                        <dl v-if="record.answers?.length" class="answers">
                            <div v-for="(answer, index) in record.answers" :key="index"><dt>{{ answer.q }}</dt><dd class="entry-text">{{ answer.a }}</dd></div>
                        </dl>
                        <p v-if="record.decided" class="muted">{{ applications ? 'Decided' : 'Invited' }} {{ record.decided }}</p>
                        <div class="row-actions">
                            <Link v-if="record.ticketUrl" :href="record.ticketUrl" class="text-link">View conversation</Link>
                            <Link v-if="record.inviteUrl" :href="record.inviteUrl" class="text-link">View invitation</Link>
                        </div>
                    </div>
                    <div class="row-actions">
                        <span class="pill" :class="{ good: ['approved', 'joined'].includes(record.status) }">{{ statuses[record.status] ?? record.status }}</span>
                        <template v-if="applications && record.status === 'pending'">
                            <button v-if="record.renewal" type="button" class="button primary" @click="open(record, 'renew')">Send new link</button>
                            <button v-else-if="templates?.length" type="button" class="button primary" @click="open(record, 'approve')">Invite</button>
                            <Link v-else-if="urls.invitations" class="text-link" :href="urls.invitations">Create a template</Link>
                            <button type="button" class="button secondary" @click="open(record, 'decline')">Decline</button>
                        </template>
                        <button v-if="record.retryEmail" type="button" class="button secondary" @click="open(record, 'retry-email')">Retry invitation email</button>
                        <button v-if="!applications && waitingEnabled && ['waiting', 'review', 'expired'].includes(record.status)" type="button" class="button primary" @click="open(record, 'waitlist')">{{ record.deliveryFailed ? 'Retry invitation' : record.status === 'review' ? 'Approve return' : 'Invite now' }}</button>
                        <button type="button" class="button secondary" :disabled="removal.processing" @click="remove(record)">{{ applications ? 'Delete application' : 'Remove entry' }}</button>
                    </div>
                </article>
            </div>
            <p v-else class="muted admission-list">{{ applications ? 'No matching applications.' : 'No matching waiting list entries.' }}</p>
            <PortalPagination :records="records" :label="applications ? 'Application pages' : 'Waiting list pages'" />
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="admission-heading">
            <form @submit.prevent="save">
                <h2 id="admission-heading">{{ actionLabel }}</h2>
                <p v-if="selected">{{ selected.name }} · {{ selected.email }}</p>
                <template v-if="action.decision === 'approve'">
                    <p>The link can be used once and expires in 14 days.</p>
                    <label>Invitation template<select v-model="action.template" aria-label="Invitation template" required><option value="" disabled>Choose a template</option><option v-for="template in templates" :key="template.id" :value="template.id">{{ template.name }}</option></select></label>
                </template>
                <p v-if="action.decision === 'renew'">The new link copies the original invitation’s servers, libraries and limits and expires in 14 days.<template v-if="selected?.original"> Original invitation {{ selected.original }}.</template></p>
                <p v-if="action.decision === 'waitlist'">{{ selected?.returning ? 'The invitation restores access to the selected server if there is a free place.' : 'Send an invitation now. A manual invitation can be sent even when the server is full.' }}</p>
                <label v-if="action.decision === 'decline'">Optional message<textarea v-model.trim="action.reason" maxlength="1000" rows="3"></textarea></label>
                <ul v-if="action.hasErrors" class="errors" role="alert"><li v-for="(error, name) in action.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="editor.close()">Cancel</button>
                    <button class="button primary" :disabled="action.processing">{{ action.decision === 'decline' ? 'Confirm decline' : 'Send invitation' }}</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.admission-list { margin-top: 1.15rem; }
.admission-row { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .75rem 1rem; padding: 1rem 0; border-top: 1px solid var(--line); }
.entry { min-width: 0; overflow-wrap: anywhere; }
.entry h2 { font-size: 1rem; margin-bottom: .35rem; }
.entry p { margin: .25rem 0; }
.entry-text { white-space: pre-wrap; }
.answers { display: grid; gap: .5rem; margin: .6rem 0; }
.answers dt { font-weight: 650; }
.answers dd { margin: .15rem 0 0; }
</style>
