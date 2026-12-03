<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, ChevronLeft, ChevronRight, Copy, Plus, Search } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, search: String, status: String,
    invitations: Object, createUrl: String, mediaServers: Array, requestsEnabled: Boolean, bulkUrl: String, templates: Array, mailEnabled: Boolean });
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
const copied = ref(false);
const form = useForm({ label: '', servers: [], expires: 7, max_uses: 1, access_days: null, seerr_access: false, request_limit: null, template: false, greeting: '', max_streams: null });
const bulk = useForm({ template_id: null, emails: '', expires: 14 });
const selectedServers = computed(() => new Map(form.servers.map(server => [server.id, server])));

function selectServer(id, checked) {
    if (checked) {
        form.servers.push({ id, libraries: [] });
    } else {
        form.servers = form.servers.filter(server => server.id !== id);
    }
}
watch(() => props.search, value => { searchTerm.value = value; });
watch(() => props.status, value => { status.value = value; });
watch(createdLink, () => { copied.value = false; });

function filters() {
    return { search: searchTerm.value || undefined, status: status.value || undefined };
}

function search() {
    router.get(props.urls.invitations, filters(), { preserveState: true, replace: true });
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
    form.post(props.createUrl, {
        preserveScroll: true,
        onSuccess: () => { form.reset(); editor.value?.close(); },
    });
}

function submitBulk() {
    bulk.post(props.bulkUrl, { onSuccess: () => { bulk.reset(); bulkEditor.value.close(); } });
}

async function copy() {
    if (!createdLink.value) return;
    try {
        await navigator.clipboard.writeText(createdLink.value);
        copied.value = true;
    } catch {
        const input = document.getElementById('invitation-url');
        await nextTick();
        input?.select();
    }
}
</script>

<template>
    <AppShell title="Invitations" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><p class="eyebrow">Club management</p><h1>Invitations</h1></div>
            <div class="row-actions">
                <button class="button secondary" type="button" @click="status = status === 'templates' ? '' : 'templates'; search()">{{ status === 'templates' ? 'All invitations' : 'Templates' }}</button>
                <button v-if="bulkUrl && templates.length" class="button secondary" type="button" @click="bulkEditor.showModal()">Bulk invitations</button>
                <button v-if="createUrl && mediaServers.length" class="button primary" type="button" @click="form.template = status === 'templates'; editor.showModal()"><Plus :size="18" /> {{ status === 'templates' ? 'New template' : 'New invitation' }}</button>
            </div>
        </header>
        <section v-if="createdLink" class="surface section share" aria-live="polite">
            <label for="invitation-url">Invitation ready to share</label>
            <div class="inline"><input id="invitation-url" :value="createdLink" readonly><button class="button secondary" type="button" @click="copy"><Copy :size="16" /> {{ copied ? 'Copied' : 'Copy link' }}</button></div>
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
                <input id="search" v-model="searchTerm" type="search" placeholder="Invitation or server">
                <label class="sr-only" for="status">Invitation status</label>
                <select id="status" v-model="status" class="status-filter" @change="search">
                    <option value="">All statuses</option><option value="open">Available</option>
                    <option value="awaiting">Awaiting approval</option><option value="withdrawn">Withdrawn</option><option value="templates">Templates</option>
                </select>
                <button class="button secondary"><Search :size="16" /> Search</button>
            </form>
            <div v-if="invitations.data.length" class="table-wrap">
                <table>
                    <thead><tr><th>Invitation</th><th>Uses</th><th>Expires</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody><tr v-for="invite in invitations.data" :key="invite.id">
                        <td><strong>{{ invite.name }}</strong><small>{{ invite.servers.join(', ') }}</small></td>
                        <td>{{ invite.uses }} / {{ invite.limit ?? '∞' }}</td>
                        <td>{{ invite.expiry ?? 'No expiry' }}</td>
                        <td><span class="pill" :class="{ good: !invite.problem }" :title="invite.problem">{{ invite.state }}</span></td>
                        <td>
                            <div class="row-actions">
                                <button v-if="invite.showLink" class="button secondary" type="button" :disabled="acting" @click="act(invite.showLink)">Show link</button>
                                <button v-if="invite.rotate" class="button secondary" type="button" :disabled="acting" @click="confirm(invite, 'rotate')">New link</button>
                                <button v-if="invite.withdraw" class="button secondary danger" type="button" :disabled="acting" @click="confirm(invite, 'withdraw')">Withdraw</button>
                                <Link v-if="invite.edit" class="text-link" :href="invite.edit" :aria-label="`Manage ${invite.name}`"><ArrowUpRight :size="18" /></Link>
                            </div>
                        </td>
                    </tr></tbody>
                </table>
            </div>
            <p v-else class="muted">No invitations found.</p>
            <nav v-if="invitations.last_page > 1" class="pagination" aria-label="Invitation pages">
                <Link v-if="invitations.prev_page_url" class="icon-button" :href="invitations.prev_page_url" aria-label="Previous page"><ChevronLeft :size="20" /></Link>
                <span>Page {{ invitations.current_page }} of {{ invitations.last_page }}</span>
                <Link v-if="invitations.next_page_url" class="icon-button" :href="invitations.next_page_url" aria-label="Next page"><ChevronRight :size="20" /></Link>
            </nav>
        </section>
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
        <dialog ref="editor" class="surface editor" aria-labelledby="create-heading">
            <form @submit.prevent="create">
                <h2 id="create-heading">{{ form.template ? 'New template' : 'New invitation' }}</h2>
                <label class="checkbox-label"><input v-model="form.template" type="checkbox"> Save as reusable template</label>
                <label>Label <input v-model="form.label" maxlength="120" :required="form.template" :placeholder="form.template ? 'Template name' : 'Optional'"></label>
                <fieldset class="server-options">
                    <legend>Media servers</legend>
                    <div v-for="server in mediaServers" :key="server.id" class="server-option">
                        <label class="checkbox-label">
                            <input type="checkbox" :checked="selectedServers.has(server.id)" @change="selectServer(server.id, $event.target.checked)">
                            <span>{{ server.name }} <small class="muted">{{ server.type }}</small></span>
                        </label>
                        <fieldset v-if="selectedServers.has(server.id) && server.libraries.length" class="library-list">
                            <legend>Libraries</legend>
                            <p class="muted">Leave empty to include all libraries.</p>
                            <label v-for="library in server.libraries" :key="library.id">
                                <input v-model="selectedServers.get(server.id).libraries" type="checkbox" :value="library.id"> {{ library.name }}
                            </label>
                        </fieldset>
                    </div>
                </fieldset>
                <div class="form-grid">
                    <label v-if="!form.template">Link expires after (days)<input v-model.number="form.expires" type="number" min="1" max="365" required></label>
                    <label>Maximum uses<input v-model.number="form.max_uses" type="number" min="1" max="1000" placeholder="Unlimited"></label>
                    <label>Access duration (days)<input v-model.number="form.access_days" type="number" min="1" max="3650" placeholder="Unlimited"></label>
                </div>
                <label>Maximum simultaneous streams<input v-model.number="form.max_streams" type="number" min="1" max="50" placeholder="Unlimited"></label>
                <label>Greeting <textarea v-model.trim="form.greeting" rows="2" maxlength="1000" placeholder="Optional"></textarea></label>
                <label v-if="requestsEnabled" class="checkbox-label"><input v-model="form.seerr_access" type="checkbox"> Include access to Requests</label>
                <label v-if="requestsEnabled && form.seerr_access">Requests per week<input v-model.number="form.request_limit" type="number" min="0" max="1000" placeholder="Unlimited"></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions"><button class="button secondary" type="button" @click="editor.close()">Cancel</button><button class="button primary" :disabled="form.processing">{{ form.template ? 'Save template' : 'Create link' }}</button></div>
            </form>
        </dialog>
        <dialog ref="bulkEditor" class="surface editor" aria-labelledby="bulk-heading">
            <form @submit.prevent="submitBulk">
                <h2 id="bulk-heading">Bulk invitations</h2>
                <p class="muted">{{ mailEnabled ? 'Each email address receives a separate single-use link.' : 'You will get a separate single-use link to share with each person.' }}</p>
                <label>Template
                    <select v-model="bulk.template_id" required>
                        <option :value="null" disabled>Choose a template</option>
                        <option v-for="template in templates" :key="template.id" :value="template.id">{{ template.name }}</option>
                    </select>
                </label>
                <label>Email addresses<textarea v-model="bulk.emails" required rows="5" maxlength="5000" placeholder="One email per line, up to 25"></textarea></label>
                <label>Links expire after (days)<input v-model.number="bulk.expires" type="number" min="1" max="365" required></label>
                <ul v-if="bulk.hasErrors" class="errors" role="alert"><li v-for="(error, field) in bulk.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button class="button secondary" type="button" @click="bulkEditor.close()">Cancel</button>
                    <button class="button primary" :disabled="bulk.processing">Create invitations</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>
