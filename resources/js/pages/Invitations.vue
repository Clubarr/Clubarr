<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, ArrowUpRight, ChevronLeft, ChevronRight, Plus, Search, Server, Ticket, Users } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import InvitationShare from '../components/InvitationShare.vue';
import InvitationJourney from '../components/admin/InvitationJourney.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, search: String, status: String,
    invitations: Object, createUrl: String, mediaServers: Array, requestsEnabled: Boolean, bulkUrl: String, templates: Array,
    mailEnabled: Boolean, groups: Array, wizards: Array, discordEnabled: Boolean, defaultExpiry: String, expiryPresets: Object, timeZone: String, totals: Object });
const page = usePage();
const createdLink = computed(() => page.flash.createdLink);
const notice = computed(() => page.flash.notice);
const batchLinks = computed(() => page.flash.batchLinks ?? []);
const searchTerm = ref(props.search);
const status = ref(props.status);
const confirmation = ref(null);
const pending = ref(null);
const acting = ref(false);
const editor = ref(null);
const bulkEditor = ref(null);
const sourceTemplate = ref('');
const kind = ref('single');
const step = ref(0);
const restricted = ref({});
const expiry = ref('7');
const unlimited = ref(false);
const stageError = ref('');
const stepHeading = ref(null);
const sharePanel = ref(null);
const steps = ['Access', 'Rules', 'Review and share'];
const kinds = [
    { id: 'single', icon: Ticket, title: 'Single-use link', description: 'One person can redeem this link.' },
    { id: 'shared', icon: Users, title: 'Shareable link', description: 'Use one link for several people. Set a limit or allow unlimited uses.' },
    { id: 'template', icon: Server, title: 'Reusable template', description: 'Save server and access settings for future invitations.' },
];
const views = [
    { id: 'open', label: 'Available links', tone: 'ok' },
    { id: 'awaiting', label: 'Awaiting approval', tone: 'warn' },
    { id: 'activation', label: 'Awaiting activation', tone: 'warn' },
    { id: 'stuck', label: 'Joining stalled', tone: 'fail' },
];
const stateTones = { Available: 'ok', Template: 'info', 'Awaiting approval': 'warn', Expired: 'off', 'Limit reached': 'info', Withdrawn: 'off', Unavailable: 'fail' };
const form = useForm({ label: '', servers: [], expires_at: props.defaultExpiry, member_group_id: '', wizard_bundle_id: '', send_to: '', send_discord: '', max_uses: 1, access_days: null, seerr_access: false, request_limit: null, template: false, greeting: '', max_streams: null });
const bulk = useForm({ template_id: null, emails: '', expires: 14, greeting: '' });
const selectedServers = computed(() => new Map(form.servers.map(server => [server.id, server])));
const selectedMedia = computed(() => props.mediaServers.filter(server => selectedServers.value.has(server.id)));
const usableTemplates = computed(() => props.templates.filter(template => template.defaults));

function selectServer(id, checked) {
    if (checked) {
        form.servers.push({ id, libraries: [] });
    } else {
        form.servers = form.servers.filter(server => server.id !== id);
        delete restricted.value[id];
    }
}
function chooseLibraries(id, limited) {
    restricted.value[id] = limited;
    if (!limited) selectedServers.value.get(id).libraries = [];
}
watch(() => props.search, value => { searchTerm.value = value; });
watch(() => props.status, value => { status.value = value; });
watch(createdLink, async link => {
    if (!link) return;
    await nextTick();
    window.requestAnimationFrame(() => {
        sharePanel.value?.focus({ preventScroll: true });
        sharePanel.value?.scrollIntoView({ block: 'center' });
    });
});

function filters() {
    return { search: searchTerm.value || undefined, status: status.value || undefined };
}

function search() {
    router.get(props.urls.invitations, filters(), { preserveState: true, replace: true });
}
function showView(value) {
    status.value = value;
    search();
}

function act(url) {
    router.post(url, filters(), {
        preserveScroll: true,
        onStart: () => { acting.value = true; },
        onFinish: () => { acting.value = false; },
        onSuccess: () => { confirmation.value?.close(); },
    });
}

async function confirm(invite, type) {
    pending.value = { type, name: invite.name, url: invite[type] };
    await nextTick();
    confirmation.value.showModal();
}

function create() {
    if (step.value === 0 && (!form.servers.length || form.servers.some(server => restricted.value[server.id] && !server.libraries.length))) {
        stageError.value = 'Select at least one server and one library on each server with limited access.';
        return;
    }
    if (step.value < 2) {
        goTo(step.value + 1);
        return;
    }

    form.post(props.createUrl, {
        preserveScroll: true,
        onSuccess: () => { form.reset(); editor.value?.close(); },
        onError: errors => {
            const fields = Object.keys(errors);
            if (fields.some(field => field.startsWith('servers') || field === 'label')) goTo(0);
            else if (fields.some(field => !['send_to', 'send_discord'].includes(field))) goTo(1);
        },
    });
}

function submitBulk() {
    bulk.post(props.bulkUrl, { onSuccess: () => { bulk.reset(); bulkEditor.value.close(); } });
}

function openEditor() {
    form.resetAndClearErrors();
    sourceTemplate.value = '';
    restricted.value = {};
    expiry.value = '7';
    step.value = 0;
    stageError.value = '';
    chooseKind(status.value === 'templates' ? 'template' : 'single');
    editor.value.showModal();
}

function chooseKind(value) {
    kind.value = value;
    form.template = value === 'template';
    unlimited.value = false;
    form.max_uses = value === 'shared' ? 10 : 1;
}

function setExpiry(value) {
    expiry.value = value;
    if (value !== 'custom') form.expires_at = value === 'never' ? null : props.expiryPresets[value];
}

function setUnlimited(value) {
    unlimited.value = value;
    form.max_uses = value ? null : 10;
}

async function goTo(index) {
    step.value = index;
    stageError.value = '';
    await nextTick();
    stepHeading.value?.focus();
}

function loadTemplate() {
    const defaults = props.templates.find(template => template.id === sourceTemplate.value)?.defaults;
    if (!defaults) return;
    Object.assign(form, JSON.parse(JSON.stringify(defaults)));
    restricted.value = Object.fromEntries(form.servers.map(server => [server.id, server.libraries.length > 0]));
    if (kind.value === 'single') form.max_uses = 1;
    unlimited.value = form.max_uses === null;
}

function librarySummary(server) {
    const libraries = selectedServers.value.get(server.id)?.libraries ?? [];
    return libraries.length ? server.libraries.filter(library => libraries.includes(library.id)).map(library => library.name).join(', ') : 'All libraries';
}
</script>

<template>
    <AppShell title="Invitations" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-invitation-center">
        <PageHeader eyebrow="Admissions" title="Invitation Control Center" description="Manage invitations, access and joining progress.">
                <button v-if="bulkUrl && usableTemplates.length" class="button secondary" type="button" @click="bulkEditor.showModal()">Bulk invitations</button>
                <button v-if="createUrl && mediaServers.length" class="button primary" type="button" @click="openEditor"><Plus :size="18" /> {{ status === 'templates' ? 'New template' : 'New invitation' }}</button>
        </PageHeader>
        <nav class="cx-invite-tabs cx-actions" aria-label="Invitation sections">
            <button type="button" class="cx-btn" :aria-pressed="status !== 'templates' && status !== 'redeemed'" @click="showView('')">Overview</button>
            <button type="button" class="cx-btn" :aria-pressed="status === 'templates'" @click="showView('templates')">Templates · {{ totals.templates }}</button>
            <button type="button" class="cx-btn" :aria-pressed="status === 'redeemed'" @click="showView('redeemed')">Redeemed · {{ totals.redeemed }}</button>
        </nav>
        <nav class="invitation-views cx-stats" aria-label="Invitation summaries">
            <button v-for="view in views" :key="view.id" class="cx-stat invitation-view" :class="['is-' + view.tone, { 'active-view': status === view.id }]"
                type="button" :aria-pressed="status === view.id" @click="showView(status === view.id ? '' : view.id)">
                <span class="cx-stat-label">{{ view.label }}</span><strong class="cx-stat-value">{{ totals[view.id] }}</strong>
            </button>
        </nav>
        <details class="cx-invite-explainer"><summary>About invitation status</summary><p class="cx-hint">Totals count invitations, not people. A shared link can be available while members are still joining. Visits and account joins are recorded observations; older invitations may have no history. Active and pending accounts count current server accounts, not unique members.</p></details>
        <section v-if="createdLink" ref="sharePanel" class="surface section" tabindex="-1" aria-label="Share invitation">
            <InvitationShare :link="createdLink" />
        </section>
        <section v-if="batchLinks.length" class="surface section" aria-live="polite">
            <h2>Bulk invitations</h2>
            <ul class="lines">
                <li v-for="entry in batchLinks" :key="entry.email">
                    <div><strong>{{ entry.email }}</strong><input v-if="entry.link" :aria-label="`Invitation link for ${entry.email}`" :value="entry.link" readonly @focus="$event.target.select()"></div>
                    <span v-if="!entry.link" class="pill good">Sent</span>
                </li>
            </ul>
        </section>
        <p v-if="notice" class="surface section" role="status">{{ notice }}</p>
        <p v-if="createUrl && !mediaServers.length" class="muted">Add an enabled media server in Management to create invitations.</p>
        <section class="surface section">
            <form class="search inline" @submit.prevent="search">
                <label class="sr-only" for="search">Search invitations</label>
                <input id="search" v-model="searchTerm" type="search" maxlength="100" placeholder="Invitation, recipient or server">
                <label class="sr-only" for="status">Invitation status</label>
                <select id="status" v-model="status" class="status-filter" @change="search">
                    <option value="">All invitations</option><option value="open">Available</option>
                    <option value="awaiting">Awaiting approval</option><option value="activation">Awaiting activation</option><option value="stuck">Joining stalled</option><option value="redeemed">Redeemed at least once</option>
                    <option value="expired">Expired</option><option value="used">Limit reached</option>
                    <option value="withdrawn">Withdrawn</option><option value="templates">Templates</option>
                </select>
                <button class="button secondary"><Search :size="16" /> Search</button>
            </form>
            <div class="cx-invite-results"><p class="cx-hint" role="status">{{ invitations.total }} {{ status === 'templates' ? 'templates' : 'invitations' }} found</p><button v-if="status || searchTerm" class="cx-btn is-ghost" type="button" @click="searchTerm = ''; showView('')">Clear filters</button></div>
            <div v-if="invitations.data.length" class="invitation-grid">
                <article v-for="invite in invitations.data" :key="invite.id" class="invitation-card">
                    <div class="card-heading">
                        <Link class="text-link invitation-name" :href="invite.edit">{{ invite.name }}</Link>
                        <StatusBadge :status="stateTones[invite.state] ?? 'off'" :label="invite.state" :title="invite.problem ?? undefined" />
                    </div>
                    <p class="muted">{{ invite.servers.join(' · ') || 'No media servers' }}</p>
                    <dl v-if="!invite.template" class="invite-facts">
                        <div><dt>Redeemed</dt><dd>{{ invite.uses }} / {{ invite.limit ?? '∞' }}</dd></div>
                        <div><dt>Link expires</dt><dd>{{ invite.expiry ?? 'Never' }}</dd></div>
                        <div><dt>Access</dt><dd>{{ invite.accessDays ? invite.accessDays + ' days' : 'No end date' }}</dd></div>
                    </dl>
                    <progress v-if="!invite.template && invite.limit" class="invite-progress" :value="invite.uses" :max="invite.limit"
                        :aria-label="invite.name + ' redemptions'"></progress>
                    <InvitationJourney :invite="invite" />
                    <details v-if="!invite.template" class="cx-invite-details">
                    <summary>Invitation details</summary>
                    <ul class="invitation-meta">
                        <li v-if="invite.usedBy.length">Used by {{ invite.usedBy.join(', ') }}</li>
                        <li v-if="invite.creator">Invited by {{ invite.creator }}</li>
                        <li v-for="delivery in invite.delivery" :key="delivery.channel" :title="delivery.sent">Sent via {{ delivery.channel }}</li>
                        <li v-if="invite.canRequest">Requests included</li>
                    </ul>
                    </details>
                    <div class="row-actions card-actions">
                        <button v-if="invite.showLink" class="button secondary" type="button" :disabled="acting" @click="act(invite.showLink)">Show link</button>
                        <Link class="button secondary" :href="invite.edit">Manage <ArrowUpRight :size="15" /></Link>
                        <details v-if="invite.rotate || invite.withdraw" class="card-more">
                            <summary>Link actions</summary>
                            <div>
                                <button v-if="invite.rotate" class="button secondary" type="button" :disabled="acting" @click="confirm(invite, 'rotate')">New link</button>
                                <button v-if="invite.withdraw" class="button secondary danger" type="button" :disabled="acting" @click="confirm(invite, 'withdraw')">Withdraw</button>
                            </div>
                        </details>
                    </div>
                </article>
            </div>
            <p v-else class="muted">No invitations found.</p>
            <nav v-if="invitations.last_page > 1" class="pagination" aria-label="Invitation pages">
                <Link v-if="invitations.prev_page_url" class="icon-button" :href="invitations.prev_page_url" aria-label="Previous page"><ChevronLeft :size="20" /></Link>
                <span>Page {{ invitations.current_page }} of {{ invitations.last_page }}</span>
                <Link v-if="invitations.next_page_url" class="icon-button" :href="invitations.next_page_url" aria-label="Next page"><ChevronRight :size="20" /></Link>
            </nav>
        </section>
        </div>
        <dialog ref="confirmation" class="surface editor" aria-labelledby="confirm-heading">
            <form v-if="pending" @submit.prevent="act(pending.url)">
                <h2 id="confirm-heading">{{ pending.type === 'rotate' ? 'Create a new link?' : 'Withdraw invitation?' }}</h2>
                <p><strong>{{ pending.name }}</strong></p>
                <p class="muted">{{ pending.type === 'rotate'
                    ? 'The existing link will stop working. The invitation keeps its current settings and usage.'
                    : 'This link will stop accepting new members. Existing members keep their access.' }}</p>
                <div class="dialog-actions">
                    <button class="button secondary" type="button" autofocus @click="confirmation.close()">Cancel</button>
                    <button class="button primary" :disabled="acting">{{ pending.type === 'rotate' ? 'Create new link' : 'Withdraw invitation' }}</button>
                </div>
            </form>
        </dialog>
        <dialog ref="editor" class="surface editor invitation-editor" aria-labelledby="create-heading">
            <form @submit.prevent="create">
                <h2 id="create-heading">{{ form.template ? 'New template' : 'New invitation' }}</h2>
                <ol class="editor-steps" aria-label="Invitation setup">
                    <li v-for="(label, index) in steps" :key="label" :aria-current="step === index ? 'step' : undefined">{{ label }}</li>
                </ol>
                <h3 ref="stepHeading" tabindex="-1">{{ steps[step] }}</h3>
                <template v-if="step === 0">
                    <fieldset class="invite-kinds">
                        <legend class="sr-only">Invitation type</legend>
                        <label v-for="item in kinds" :key="item.id" class="kind-option" :class="{ 'active-view': kind === item.id }">
                            <input type="radio" name="invitation-type" :checked="kind === item.id" @change="chooseKind(item.id)">
                            <component :is="item.icon" :size="18" aria-hidden="true" />
                            <span><strong>{{ item.title }}</strong><small class="muted">{{ item.description }}</small></span>
                        </label>
                    </fieldset>
                    <label v-if="!form.template && usableTemplates.length">Start from a template
                        <select v-model="sourceTemplate" @change="loadTemplate">
                            <option value="">Choose a template</option>
                            <option v-for="item in usableTemplates" :key="item.id" :value="item.id">{{ item.name }}</option>
                        </select>
                    </label>
                    <label>{{ form.template ? 'Template name' : 'Invitation label' }}
                        <input v-model.trim="form.label" maxlength="120" :required="form.template" :placeholder="form.template ? '' : 'Optional'">
                    </label>
                    <fieldset class="server-options">
                        <legend>Media servers</legend>
                        <div v-for="server in mediaServers" :key="server.id" class="server-option">
                            <label class="checkbox-label">
                                <input type="checkbox" :checked="selectedServers.has(server.id)" @change="selectServer(server.id, $event.target.checked)">
                                <span>{{ server.name }} <small class="muted">{{ server.type }}</small></span>
                            </label>
                            <template v-if="selectedServers.has(server.id) && server.libraries.length">
                                <label :for="'library-mode-' + server.id" class="library-mode">Library access on {{ server.name }}
                                    <select :id="'library-mode-' + server.id" :value="restricted[server.id] ? 'selected' : 'all'"
                                        @change="chooseLibraries(server.id, $event.target.value === 'selected')">
                                        <option value="all">All libraries</option><option value="selected">Select libraries</option>
                                    </select>
                                </label>
                                <fieldset v-if="restricted[server.id]" class="library-list">
                                    <legend class="sr-only">Libraries on {{ server.name }}</legend>
                                    <label v-for="library in server.libraries" :key="library.id">
                                        <input v-model="selectedServers.get(server.id).libraries" type="checkbox" :value="library.id"> {{ library.name }}
                                    </label>
                                </fieldset>
                            </template>
                            <p v-else-if="selectedServers.has(server.id)" class="muted">All libraries on this server are included.</p>
                        </div>
                    </fieldset>
                </template>
                <template v-else-if="step === 1">
                    <div class="form-grid">
                        <label v-if="!form.template">Link expires
                            <select :value="expiry" @change="setExpiry($event.target.value)">
                                <option value="1">In 1 day</option><option value="7">In 7 days</option><option value="30">In 30 days</option>
                                <option value="custom">Choose date and time</option><option value="never">Never</option>
                            </select>
                        </label>
                        <label v-if="!form.template && expiry === 'custom'">Expiry date and time ({{ timeZone }})<input v-model="form.expires_at" type="datetime-local" required></label>
                        <label>Member access duration (days)<input v-model.number="form.access_days" type="number" min="1" max="36500" placeholder="No end date"></label>
                    </div>
                    <p class="muted">Member access duration starts at redemption.</p>
                    <template v-if="kind !== 'single'">
                        <label class="checkbox-label"><input type="checkbox" :checked="unlimited" @change="setUnlimited($event.target.checked)"> Allow unlimited redemptions</label>
                        <label v-if="!unlimited">Maximum redemptions<input v-model.number="form.max_uses" type="number" min="1" max="10000" required></label>
                    </template>
                    <label v-if="requestsEnabled" class="checkbox-label"><input v-model="form.seerr_access" type="checkbox"> Include access to Requests</label>
                    <label v-if="requestsEnabled && form.seerr_access">Requests per week<input v-model.number="form.request_limit" type="number" min="0" max="1000" placeholder="Unlimited"></label>
                    <details class="invite-advanced">
                        <summary>Advanced access settings</summary>
                        <label>Maximum simultaneous streams<input v-model.number="form.max_streams" type="number" min="1" max="50" placeholder="Unlimited"></label>
                        <label v-if="groups.length">Member group<select v-model="form.member_group_id"><option value="">None</option><option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option></select></label>
                        <label v-if="wizards.length">Onboarding guide<select v-model="form.wizard_bundle_id"><option value="">Standard steps</option><option v-for="bundle in wizards" :key="bundle.id" :value="bundle.id">{{ bundle.name }}</option></select></label>
                    </details>
                </template>
                <template v-else>
                    <div class="review">
                        <strong>{{ form.label || kinds.find(item => item.id === kind).title }}</strong>
                        <ul>
                            <li v-for="server in selectedMedia" :key="server.id">{{ server.name }} · {{ librarySummary(server) }}</li>
                        </ul>
                        <dl class="invite-facts">
                            <div v-if="!form.template"><dt>Redeem by</dt><dd>{{ form.expires_at ? form.expires_at.replace('T', ' ') + ' ' + timeZone : 'No expiry' }}</dd></div>
                            <div><dt>Redemptions</dt><dd>{{ form.max_uses ?? 'Unlimited' }}</dd></div>
                            <div><dt>Member access</dt><dd>{{ form.access_days ? form.access_days + ' days' : 'No end date' }}</dd></div>
                            <div><dt>Requests</dt><dd>{{ form.seerr_access ? (form.request_limit ?? 'Unlimited') + ' per week' : 'Not included' }}</dd></div>
                        </dl>
                    </div>
                    <label>Welcome message<textarea v-model.trim="form.greeting" rows="2" maxlength="1000" placeholder="Optional"></textarea></label>
                    <div v-if="!form.template && (mailEnabled || discordEnabled)" class="form-grid">
                        <label v-if="mailEnabled">Email the invitation to<input v-model.trim="form.send_to" type="email" maxlength="190" placeholder="Optional"></label>
                        <label v-if="discordEnabled">Discord user ID<input v-model.trim="form.send_discord" inputmode="numeric" pattern="[0-9]{15,22}" maxlength="22" placeholder="Optional"></label>
                    </div>
                    <p v-if="!form.template" class="muted">Copy or share the link after you create it.</p>
                </template>
                <p v-if="stageError" class="request-error" role="alert">{{ stageError }}</p>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button v-if="step === 0" class="button secondary" type="button" @click="editor.close()">Cancel</button>
                    <button v-else class="button secondary" type="button" :disabled="form.processing" @click="goTo(step - 1)">Back</button>
                    <button class="button primary" :disabled="form.processing">{{ step < 2 ? 'Continue' : form.template ? 'Save template' : 'Create link' }}
                        <ArrowRight v-if="step < 2" :size="16" />
                    </button>
                </div>
            </form>
        </dialog>
        <dialog ref="bulkEditor" class="surface editor" aria-labelledby="bulk-heading">
            <form @submit.prevent="submitBulk">
                <h2 id="bulk-heading">Bulk invitations</h2>
                <p class="muted">{{ mailEnabled ? 'Each email address receives a separate single-use link.' : 'You will get a separate single-use link to share with each person.' }}</p>
                <label>Template
                    <select v-model="bulk.template_id" required>
                        <option :value="null" disabled>Choose a template</option>
                        <option v-for="template in usableTemplates" :key="template.id" :value="template.id">{{ template.name }}</option>
                    </select>
                </label>
                <label>Email addresses<textarea v-model="bulk.emails" required rows="5" maxlength="5000" placeholder="One email per line, up to 25"></textarea></label>
                <label>Links expire after (days)<input v-model.number="bulk.expires" type="number" min="1" max="365" required></label>
                <label>Greeting (optional)<textarea v-model.trim="bulk.greeting" rows="2" maxlength="1000"></textarea></label>
                <ul v-if="bulk.hasErrors" class="errors" role="alert"><li v-for="(error, field) in bulk.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button class="button secondary" type="button" @click="bulkEditor.close()">Cancel</button>
                    <button class="button primary" :disabled="bulk.processing">Create invitations</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.invitation-views, .invitation-grid { display: grid; gap: .75rem; }
.cx-invitation-center { display: grid; gap: .85rem; width: 100%; min-width: 0; }
.cx-invitation-center > * { min-width: 0; }
.cx-invitation-center :deep(.cx-page-header > div) { min-width: 0; overflow-wrap: anywhere; }
.cx-invitation-center :deep(.cx-page-header .button) { white-space: normal; max-width: 100%; }
.cx-invite-tabs .cx-btn[aria-pressed=true] { border-color: var(--cx-accent); background: var(--cx-surface-2); }
.cx-invite-explainer { padding: .55rem .75rem; border: 1px solid var(--cx-line); border-radius: var(--cx-radius); }
.cx-invite-explainer summary, .cx-invite-details summary { cursor: pointer; color: var(--cx-muted); font-size: .8rem; }
.cx-invite-results { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .4rem; margin-top: .5rem; }
.invitation-views { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.invitation-views > *, .invitation-grid > * { min-width: 0; }
.cx-invitation-center .search input, .cx-invitation-center .search select { min-width: 0; max-width: 100%; }
.cx-invitation-center .search { flex-wrap: wrap; }
.invitation-card :deep(.cx-status) { max-width: 100%; white-space: normal; overflow-wrap: anywhere; }
.invitation-card :deep(.cx-status svg) { flex-shrink: 0; }
.invitation-card .card-heading > * { min-width: 0; max-width: 100%; }
.invitation-card p, .invite-facts dd { overflow-wrap: anywhere; }
.invite-facts > * { min-width: 0; }
.cx-invite-details .invitation-meta { margin-top: .5rem; }
@media (max-width: 720px) {
    .invitation-views { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
    .invitation-grid { grid-template-columns: minmax(0, 1fr); }
    .cx-invitation-center .search input, .cx-invitation-center .search select { flex: 1 1 100%; width: 100%; }
    .cx-invitation-center .card-actions .button { min-height: 2.5rem; white-space: normal; }
    .cx-invitation-center :deep(.cx-page-header .button) { min-height: 2.5rem; }
}
.invitation-view { display: grid; text-align: left; gap: .25rem; padding: .8rem 1rem; cursor: pointer; color: var(--foreground); }
.invitation-view span { color: var(--cx-muted); font-size: .78rem; overflow-wrap: anywhere; }
.invitation-view strong { font-size: 1.4rem; }
.invitation-view.active-view { outline: 2px solid var(--cx-accent); outline-offset: -2px; }
.kind-option.active-view { border-color: var(--accent); background: color-mix(in srgb, var(--accent) 10%, var(--base)); }
.invitation-grid { margin-top: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); }
.invitation-card { display: flex; flex-direction: column; border: 1px solid var(--line); border-radius: .75rem; padding: .9rem; min-width: 0; gap: .55rem; }
.card-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
.invitation-name { font-size: 1.05rem; font-weight: 720; overflow-wrap: anywhere; }
.invitation-card p, .invitation-meta, .invite-facts { margin: 0; }
.invite-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(6rem, 1fr)); gap: .6rem; }
.invite-facts dt, .invitation-meta { color: var(--quiet); font-size: .8rem; }
.invite-facts dd { margin: .15rem 0 0; }
.invitation-meta { padding-left: 1.2rem; overflow-wrap: anywhere; }
.invite-progress { width: 100%; height: .35rem; accent-color: var(--accent); }
.card-actions { margin-top: auto; padding-top: .35rem; }
.card-more summary, .invite-advanced summary { cursor: pointer; color: var(--quiet); }
.card-more div { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .4rem; }
.invitation-editor { width: min(100% - 1.5rem, 63rem); max-height: min(90dvh, 58rem); padding: clamp(1rem, 3vw, 2rem); }
.invitation-editor h2 { font-size: clamp(1.35rem, 3vw, 1.9rem); }
.editor-steps { display: flex; flex-wrap: wrap; gap: .4rem; list-style: none; margin: 0; padding: 0; }
.editor-steps li { padding: .35rem .65rem; border-radius: .45rem; color: var(--quiet); }
.editor-steps li[aria-current] { color: var(--accent); background: color-mix(in srgb, var(--accent) 12%, var(--base)); }
.invite-kinds, .review { display: grid; gap: .55rem; }
.invite-kinds, .invitation-editor .server-options { grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); margin: 0; padding: 0; border: 0; min-width: 0; }
.invitation-editor .server-options { display: grid; gap: .55rem; }
.invitation-editor .kind-option:not(.library-list label) { margin: 0; display: grid; grid-template-columns: auto auto minmax(0, 1fr); align-content: start; align-items: start; gap: .55rem; border: 1px solid var(--line); border-radius: .65rem; padding: .8rem; cursor: pointer; }
.invitation-editor .server-option .checkbox-label:not(.library-list label), .invitation-editor .checkbox-label:not(.library-list label) { display: flex; align-items: center; gap: .55rem; }
.invitation-editor input:is([type="radio"], [type="checkbox"]) { width: auto; margin: .2rem 0 0; accent-color: var(--accent); }
.invitation-editor .dialog-actions { position: sticky; bottom: -.25rem; z-index: 1; background: var(--panel); padding: .85rem 0 .4rem; border-top: 1px solid var(--line); }
.kind-option input { width: auto; }
.kind-option small { display: block; font-size: .82rem; }
.library-mode { margin: .5rem 0 .25rem; }
.invite-advanced label { margin-top: .7rem; }
.review { border: 1px solid var(--line); border-radius: .65rem; padding: .85rem; }
.review ul { margin: 0; padding-left: 1.2rem; }
</style>
