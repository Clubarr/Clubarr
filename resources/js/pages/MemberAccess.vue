<script setup>
import { Deferred, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Clapperboard, Play } from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import AccessHighlights from '../components/AccessHighlights.vue';
import { focusFragment } from '../support/focusFragment.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, summary: Object, expired: Boolean,
    accounts: Array, announcements: Array, linkable: Array, linkUrl: String, extensionUrl: String,
    extensionPending: Boolean, helpText: String, highlights: Object,
});
const page = usePage();
const dialog = ref(null);
const mode = ref('');
const selected = ref(null);
const password = useForm({ password: '', password_confirmation: '' });
const link = useForm({ server: null, username: '', password: '' });
const extension = useForm({ note: '' });
const form = computed(() => ({ password, link, extension })[mode.value]);
const title = computed(() => ({
    password: `New password for ${selected.value?.name}`,
    link: 'Link an existing server account',
    extension: 'Ask for more time',
})[mode.value]);
const renew = useForm({});
const check = useForm({});
onMounted(() => focusFragment(/^server-\d+$/));

async function open(which, account = null) {
    selected.value = account;
    mode.value = which;
    form.value.reset();
    form.value.clearErrors();
    await nextTick();
    dialog.value.showModal();
}
function save() {
    const url = { password: selected.value?.password.url, link: props.linkUrl, extension: props.extensionUrl }[mode.value];
    form.value.post(url, {
        preserveScroll: true,
        onSuccess: () => { form.value.reset(); dialog.value.close(); },
    });
}
function changePassword(account) {
    if (account.password.external) {
        renew.post(account.password.url);
    } else {
        open('password', account);
    }
}
function attendance(event) {
    router.post(event.url, { coming: !event.coming }, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="My access" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div>
                <h1>My access</h1>
                <p v-if="summary.ends" class="expiry">{{ expired ? 'Access ended' : 'Access ends' }} {{ summary.ends }}</p>
            </div>
            <div class="row-actions">
                <a class="button secondary" :href="urls.join">Enter invitation code</a>
                <button v-if="linkable.length" class="button secondary" type="button" @click="open('link')">Link an existing account</button>
                <button v-if="extensionUrl" class="button secondary" type="button" @click="open('extension')">Ask for more time</button>
            </div>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <p v-if="renew.errors.access" class="surface section request-error" role="alert">{{ renew.errors.access }}</p>
        <p v-if="extensionPending" class="muted">Your request for more time is awaiting a decision.</p>
        <article v-for="announcement in announcements" :key="announcement.id" class="surface section notice">
            <h2>{{ announcement.title }}</h2><p>{{ announcement.body }}</p>
        </article>
        <section>
            <div class="section-heading"><h2>Your servers</h2></div>
            <div v-if="accounts.length" class="member-grid">
                <article v-for="account in accounts" :id="`server-${account.id}`" :key="account.id" class="surface member-card" tabindex="-1">
                    <div class="server-mark"><Clapperboard :size="22" /></div>
                    <div>
                        <span class="muted">{{ account.type }}</span>
                        <h3>{{ account.name }}</h3>
                    </div>
                    <span class="pill" :class="{ good: account.status === 'active', caution: account.status === 'pending' }">{{ account.label }}</span>
                    <Link v-if="account.returnUrl" class="text-link" :href="account.returnUrl">Request access again</Link>
                    <dl v-if="account.status === 'active'" class="access-details">
                        <dt v-if="account.username">User name</dt><dd v-if="account.username">{{ account.username }}</dd>
                        <dt>Libraries</dt><dd>{{ account.libraries === null ? 'All' : (account.libraries.join(', ') || 'Unavailable') }}</dd>
                    </dl>
                    <p v-if="account.plex" class="muted">Accept the invitation in Plex to finish setting up access.</p>
                    <p v-if="account.status === 'pending' && account.lastCheck" class="muted">Last checked {{ account.lastCheck }}</p>
                    <p v-if="account.status === 'disabled'" class="muted">This account is paused. Contact the person who invited you.</p>
                    <div class="inline">
                        <a v-if="account.watch" class="button primary" :href="account.watch" target="_blank" rel="noopener noreferrer"><Play :size="16" /> Watch now</a>
                        <a v-if="account.claim" class="button primary" :href="account.claim" target="_blank" rel="noopener noreferrer">Finish setup <ArrowUpRight :size="16" /></a>
                        <a v-if="account.plex" class="button secondary" href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer">Open Plex invitations <ArrowUpRight :size="16" /></a>
                        <button v-if="account.renew" class="button secondary" type="button" :disabled="renew.processing" @click="renew.post(account.renew, { preserveScroll: true })">Get a new link</button>
                        <button v-if="account.checkUrl" class="button secondary" type="button" :disabled="check.processing" @click="check.post(account.checkUrl, { preserveScroll: true })">Check access again</button>
                        <a v-if="account.status !== 'active'" class="button secondary" :href="account.helpUrl">Get help</a>
                        <button v-if="account.password" class="button secondary" type="button" :disabled="renew.processing" @click="changePassword(account)">New password</button>
                    </div>
                </article>
            </div>
            <div v-else class="surface section">
                <h3>No media access yet</h3>
                <p class="muted">Open the invitation you received, or enter its code above.</p>
            </div>
        </section>

        <section v-if="summary.groups.length || summary.requests !== null || urls.inviteFriend || urls.devices" class="surface section">
            <h2>Membership</h2>
            <dl class="access-details">
                <dt v-if="summary.groups.length">Groups</dt><dd v-if="summary.groups.length">{{ summary.groups.join(', ') }}</dd>
                <dt v-if="summary.requests !== null">Requests</dt><dd v-if="summary.requests !== null">{{ summary.requests }}</dd>
                <dt v-if="summary.invites !== null">Friend invitations left</dt><dd v-if="summary.invites !== null">{{ summary.invites }}</dd>
            </dl>
            <div class="inline">
                <Link v-if="urls.inviteFriend" class="text-link" :href="urls.inviteFriend">Invite a friend</Link>
                <Link v-if="urls.devices" class="text-link" :href="urls.devices">My devices</Link>
            </div>
        </section>

        <Deferred data="highlights">
            <template #fallback><p class="muted" role="status">Loading member activity…</p></template>
            <AccessHighlights :data="highlights" :urls="urls" @attendance="attendance" />
        </Deferred>
        <section v-if="helpText" class="surface section notice"><h2>Getting started</h2><p>{{ helpText }}</p></section>

        <dialog ref="dialog" class="surface editor" aria-labelledby="access-dialog-title">
            <form v-if="form" @submit.prevent="save">
                <h2 id="access-dialog-title">{{ title }}</h2>
                <template v-if="mode === 'password'">
                    <label>New password<input v-model="password.password" type="password" minlength="10" autocomplete="new-password" required></label>
                    <label>Password again<input v-model="password.password_confirmation" type="password" autocomplete="new-password" required></label>
                </template>
                <template v-else-if="mode === 'link'">
                    <label>Server<select v-model="link.server" required><option :value="null" disabled>Choose a server</option><option v-for="server in linkable" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label>User name on the server<input v-model="link.username" maxlength="100" required></label>
                    <label>Password on the server<input v-model="link.password" type="password" maxlength="200" autocomplete="current-password" required></label>
                </template>
                <label v-else>Note (optional)<textarea v-model="extension.note" rows="3" maxlength="1000"></textarea></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button class="button secondary" type="button" @click="dialog.close()">Cancel</button>
                    <button class="button primary" :disabled="form.processing">{{ mode === 'extension' ? 'Send request' : 'Save' }}</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.member-card { scroll-margin-top: 1rem; }
.member-card:focus, .member-card:target { outline: 2px solid var(--accent); outline-offset: 3px; }
</style>
