<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import InvitationShare from '../components/InvitationShare.vue';
import PageHeader from '../components/admin/PageHeader.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, invitation: Object, servers: Array, groups: Array, wizards: Array, rows: Array, delivery: Array, lastFailure: Object, followupFailure: Object, rollbackIssues: Array, saveUrl: String, actionUrl: String, removeUrl: String, canSend: Boolean, mailEnabled: Boolean, discordEnabled: Boolean, templateStatus: Object });
const page = usePage();
const invite = props.invitation;
const form = useForm({ label: invite.label, greeting: invite.greeting, expires_at: invite.expiry, max_uses: invite.max_uses, access_days: invite.access_days, max_streams: invite.max_streams, seerr_access: invite.seerr_access, request_limit: invite.request_limit, member_group_id: invite.member_group_id, wizard_bundle_id: invite.wizard_bundle_id, servers: invite.selected.map(server => ({ ...server, libraries: [...server.libraries] })) });
const action = useForm({ action: '', label: '', expires_at: invite.new_link_expiry, greeting: invite.greeting, send_to: '', send_discord: '' });
const deletion = useForm({});
const selected = computed(() => new Map(form.servers.map(server => [server.id, server])));

function select(server, checked) {
    if (checked) form.servers.push({ id: server.id, all: true, libraries: [] });
    else form.servers = form.servers.filter(item => item.id !== server.id);
}
function remove() {
    if (window.confirm('Delete this invitation from Clubarr? This cannot be undone.')) deletion.delete(props.removeUrl);
}
function run(name) {
    if (name === 'decline' && !window.confirm('Decline this invitation?')) return;
    if (name === 'remind' && !window.confirm('Send reminders to members with pending access?')) return;
    action.action = name;
    action.post(props.actionUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="invitation.label || 'Invitation details'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <Link class="text-link" :href="urls.invitations"><ArrowLeft :size="16" /> Invitation Control Center</Link>
        <PageHeader eyebrow="Admissions" :title="invitation.label || 'Invitation details'" :description="invitation.template ? 'Reusable invitation settings' : 'Access settings and joining progress'">
            <template v-if="!invitation.template">
                <a class="button secondary" href="#invitation-progress">Joining progress</a>
                <a class="button secondary" href="#invitation-settings">Access settings</a>
            </template>
        </PageHeader>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section v-if="invitation.awaiting || invitation.template" class="surface section">
            <template v-if="invitation.awaiting">
                <h2>Awaiting approval</h2>
                <div class="row-actions">
                    <button class="button primary" :disabled="action.processing" @click="run('approve')">Approve</button>
                    <button class="button secondary" :disabled="action.processing" @click="run('decline')">Decline</button>
                </div>
            </template>
            <template v-else>
                <h2>Create from this template</h2>
                <div v-if="templateStatus && !templateStatus.ready" class="cx-template-notice" role="status">
                    <p><strong>Repair template before creating invitations.</strong></p>
                    <p v-for="issue in templateStatus.issues" :key="issue">{{ issue }}</p>
                    <a class="text-link" href="#invitation-settings">Edit access settings</a>
                </div>
                <form v-else class="settings-form" @submit.prevent="run('use-template')">
                    <label>Invitation name<input v-model.trim="action.label" maxlength="120"></label>
                    <label>Link expires<input v-model="action.expires_at" type="datetime-local"></label>
                    <label>Welcome message<textarea v-model="action.greeting" rows="2" maxlength="1000"></textarea></label>
                    <label v-if="mailEnabled">Send to (optional)<input v-model.trim="action.send_to" type="email" maxlength="190"></label>
                    <label v-if="discordEnabled">Discord user ID (optional)<input v-model.trim="action.send_discord" inputmode="numeric" pattern="[0-9]{15,22}" maxlength="22"></label>
                    <button class="button secondary" :disabled="action.processing">Create invitation</button>
                </form>
            </template>
        </section>
        <section v-if="page.flash.createdLink" class="surface section" aria-label="Share invitation">
            <InvitationShare :link="page.flash.createdLink" />
        </section>
        <section v-if="canSend" class="surface section">
            <h2>Send invitation</h2>
            <form class="settings-form" @submit.prevent="run('send')">
                <label>Send to<input v-model.trim="action.send_to" type="email" maxlength="190" required></label>
                <button class="button secondary" :disabled="action.processing">Send by email</button>
            </form>
        </section>
        <section id="invitation-settings" class="surface section">
            <h2>{{ invitation.template ? 'Template settings' : 'Invitation settings' }}</h2>
            <form class="settings-form" @submit.prevent="form.post(saveUrl, { preserveScroll: true })">
                <label>Name<input v-model.trim="form.label" maxlength="120" :required="invitation.template"></label>
                <label>Welcome message<textarea v-model="form.greeting" rows="3" maxlength="1000"></textarea></label>
                <div class="form-grid">
                    <label v-if="!invitation.template">Link expires<input v-model="form.expires_at" type="datetime-local"></label>
                    <label>Maximum uses<input v-model.number="form.max_uses" type="number" min="1" max="10000" placeholder="Unlimited"></label>
                    <label>Access duration (days)<input v-model.number="form.access_days" type="number" min="1" max="36500" placeholder="Unlimited"></label>
                    <label>Concurrent streams<input v-model.number="form.max_streams" type="number" min="1" max="50" placeholder="Unlimited"></label>
                    <label>Member group<select v-model="form.member_group_id"><option :value="null">None</option><option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option></select></label>
                    <label>Setup guide<select v-model="form.wizard_bundle_id"><option :value="null">Default</option><option v-for="wizard in wizards" :key="wizard.id" :value="wizard.id">{{ wizard.name }}</option></select></label>
                </div>
                <label class="checkbox-label"><input v-model="form.seerr_access" type="checkbox"> Allow requests</label>
                <label v-if="form.seerr_access">Requests per week<input v-model.number="form.request_limit" type="number" min="0" max="1000" placeholder="Unlimited"></label>
                <fieldset class="server-option">
                    <legend>Media servers</legend>
                    <div v-for="server in servers" :key="server.id" class="server-option">
                        <label class="checkbox-label"><input type="checkbox" :checked="selected.has(server.id)" @change="select(server, $event.target.checked)"> {{ server.name }} {{ server.enabled ? '' : '(disabled)' }}</label>
                        <template v-if="selected.has(server.id)">
                            <label class="checkbox-label"><input v-model="selected.get(server.id).all" type="checkbox"> All libraries</label>
                            <div v-if="!selected.get(server.id).all" class="library-list">
                                <label v-for="library in server.libraries" :key="library.external_id"><input v-model="selected.get(server.id).libraries" type="checkbox" :value="library.external_id"> {{ library.name }}</label>
                            </div>
                        </template>
                    </div>
                </fieldset>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
                <button class="button primary" :disabled="form.processing || !form.servers.length">Save changes</button>
            </form>
        </section>
        <section v-if="!invitation.template" id="invitation-progress" class="surface section">
            <h2>Invitation progress</h2>
            <p v-if="!delivery.length" class="muted">No recorded email or Discord delivery. Links shared manually can still be opened and redeemed.</p>
            <ul v-else class="lines" aria-label="Recorded delivery">
                <li v-for="entry in delivery" :key="entry.channel"><strong>Sent via {{ entry.channel }}</strong><span>{{ entry.sent }}</span></li>
            </ul>
            <p v-if="lastFailure" class="muted"><strong>Latest setup failure</strong> · {{ lastFailure.when }} · {{ lastFailure.reason }}</p>
            <details v-if="rollbackIssues?.length" class="muted" open>
                <summary><strong>Rollback review required</strong></summary>
                <p>These are historical cleanup warnings, not proof of current server state. Check the affected servers before trying another redemption. Never delete an existing member by guesswork.</p>
                <ul>
                    <li v-for="(issue, index) in rollbackIssues" :key="index">{{ issue.when }} · {{ servers.find(server => server.id === issue.serverId)?.name ?? ('Server #' + issue.serverId) }} · {{ issue.reason }}</li>
                </ul>
            </details>
            <p v-if="followupFailure" class="muted" role="status"><strong>Latest post-join issue</strong> · {{ followupFailure.when }} · {{ followupFailure.step }}. The account was saved; review the member and task before retrying.</p>
            <div class="row-actions"><button class="button secondary" :disabled="action.processing" @click="run('check')">Check servers</button><button class="button secondary" :disabled="action.processing" @click="run('remind')">Remind members waiting for access</button></div>
            <ul v-if="rows.length" class="lines">
                <li v-for="row in rows" :key="row.id">
                    <div class="progress-entry">
                        <Link v-if="row.memberUrl" class="text-link" :href="row.memberUrl">{{ row.who }}</Link>
                        <strong v-else>{{ row.who || 'Visitor' }}</strong>
                        <span v-if="row.email">{{ row.email }}</span>
                        <span>Opened {{ row.opened }}</span>
                        <span v-if="row.accountAt">{{ row.ownAccount ? 'Linked an existing account' : 'Created an account' }} · {{ row.accountAt }}</span>
                        <span v-for="account in row.accounts" :key="account.id">
                            {{ account.server }} · {{ account.status }}<template v-if="account.username"> ({{ account.username }})</template>
                            <Link v-if="account.setupUrl" class="text-link" :href="account.setupUrl" :aria-label="'Manage setup for ' + account.server">Manage setup</Link>
                        </span>
                        <span v-for="note in row.waiting" :key="note">{{ note }}</span>
                        <span v-if="row.reminded">Reminded {{ row.reminded }}</span>
                    </div>
                    <span class="pill">{{ row.state }}</span>
                </li>
            </ul>
            <p v-else class="muted">Nobody has opened this invitation yet.</p>
        </section>
        <section v-if="removeUrl" class="surface section">
            <h2>Delete {{ invitation.template ? 'template' : 'invitation' }}</h2>
            <button type="button" class="button secondary danger" :disabled="deletion.processing" @click="remove">Delete from Clubarr</button>
        </section>
        <p v-for="(error, name) in action.errors" :key="name" class="errors" role="alert">{{ error }}</p>
    </AppShell>
</template>

<style scoped>
.progress-entry { display: grid; gap: .25rem; min-width: 0; overflow-wrap: anywhere; }
.cx-template-notice { color: var(--cx-warn); overflow-wrap: anywhere; display: grid; gap: .35rem; }
</style>
