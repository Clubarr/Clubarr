<script setup>
import { Deferred, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, KeyRound, Play, Server } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import AccessHighlights from '../components/AccessHighlights.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import MxStatus from '../components/member/MxStatus.vue';
import { focusFragment } from '../support/focusFragment.js';
import { t } from '../support/i18n.js';
import { filterAccounts } from '../support/memberPortalV3.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, summary: Object, expired: Boolean,
    accounts: Array, announcements: Array, linkable: Array, linkUrl: String, extensionUrl: String,
    extensionPending: Boolean, helpText: String, highlights: Object,
});
const page = usePage();
const dialogOpen = ref(false);
const mode = ref('');
const selected = ref(null);
const password = useForm({ password: '', password_confirmation: '' });
const link = useForm({ server: null, username: '', password: '' });
const extension = useForm({ note: '' });
const form = computed(() => ({ password, link, extension })[mode.value]);
const title = computed(() => ({
    password: t('New password for :name', { name: selected.value?.name }),
    link: t('Link an existing server account'),
    extension: t('Ask for more time'),
})[mode.value] ?? '');
const renew = useForm({});
const check = useForm({});
onMounted(() => focusFragment(/^server-\d+$/));

function open(which, account = null) {
    selected.value = account;
    mode.value = which;
    form.value.reset();
    form.value.clearErrors();
    dialogOpen.value = true;
}
function save() {
    const url = { password: selected.value?.password.url, link: props.linkUrl, extension: props.extensionUrl }[mode.value];
    form.value.post(url, {
        preserveScroll: true,
        onSuccess: () => { form.value.reset(); dialogOpen.value = false; },
    });
}
function changePassword(account) {
    if (account.password.external) {
        renew.post(account.password.url);
    } else {
        open('password', account);
    }
}
const statusOf = account => ({ active: 'active', pending: 'pending' }[account.status] ?? 'inactive');
const serverQuery = ref('');
const serverState = ref('');
const shownServers = computed(() => filterAccounts(props.accounts, serverQuery.value).filter(account => !serverState.value || statusOf(account) === serverState.value));
function attendance(event) {
    router.post(event.url, { coming: !event.coming }, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="t('My access')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('My access') }}</h1>
                <p v-if="summary.ends" class="acc-expiry"><MxStatus v-if="expired" status="expired" />{{ expired ? t('Access ended') : t('Access ends') }} {{ summary.ends }}</p>
            </div>
            <div class="mx-head-actions">
                <a class="mx-btn" :href="urls.join">{{ t('Enter invitation code') }}</a>
                <button v-if="linkable.length" class="mx-btn" type="button" @click="open('link')">{{ t('Link an existing account') }}</button>
                <button v-if="extensionUrl" class="mx-btn" type="button" @click="open('extension')">{{ t('Ask for more time') }}</button>
            </div>
        </header>
        <MxNotice v-if="page.flash.notice" tone="ok" :title="page.flash.notice" role="status" />
        <MxNotice v-if="renew.errors.access" tone="fail" :title="renew.errors.access" />
        <MxNotice v-if="extensionPending" tone="info" :title="t('Your request for more time is awaiting a decision.')" />
        <MxNotice v-for="announcement in announcements" :key="announcement.id" tone="info" :title="announcement.title">{{ announcement.body }}</MxNotice>

        <MxSection :title="t('Your servers')">
            <form v-if="accounts.length > 1" class="acc-filters" role="search" @submit.prevent>
                <input v-model="serverQuery" class="mx-input" type="search" maxlength="100" :aria-label="t('Search your servers')" :placeholder="t('Search your servers')">
                <select v-model="serverState" :aria-label="t('Status')"><option value="">{{ t('All statuses') }}</option><option value="active">{{ t('Active') }}</option><option value="pending">{{ t('Pending') }}</option><option value="inactive">{{ t('Inactive') }}</option></select>
            </form>
            <div v-if="shownServers.length" class="mx-grid acc-grid">
                <article v-for="account in shownServers" :id="`server-${account.id}`" :key="account.id" class="mx-card acc-card" :class="`is-${account.status}`" tabindex="-1">
                    <div class="acc-head">
                        <div class="acc-name">
                            <h3>{{ account.name }}</h3>
                            <span class="mx-muted mx-small">{{ account.type }}</span>
                        </div>
                        <MxStatus :status="statusOf(account)" :label="account.label" />
                    </div>
                    <Link v-if="account.returnUrl" class="mx-link" :href="account.returnUrl">{{ t('Request access again') }}</Link>
                    <dl v-if="account.status === 'active'" class="mx-facts">
                        <div v-if="account.username"><dt>{{ t('User name') }}</dt><dd>{{ account.username }}</dd></div>
                        <div><dt>{{ t('Libraries') }}</dt><dd>{{ account.libraries === null ? t('All') : (account.libraries.join(', ') || t('Unavailable')) }}</dd></div>
                    </dl>
                    <p v-if="account.plex" class="acc-note">{{ t('Accept the invitation in Plex to finish setting up access.') }}</p>
                    <p v-if="account.status === 'pending' && account.lastCheck" class="mx-muted mx-small">{{ t('Last checked :when', { when: account.lastCheck }) }}</p>
                    <p v-if="account.status === 'disabled'" class="acc-note">{{ t('This account is paused. Contact the person who invited you.') }}</p>
                    <div class="acc-actions">
                        <a v-if="account.watch" class="mx-btn mx-btn-primary" :href="account.watch" target="_blank" rel="noopener noreferrer"><Play :size="16" aria-hidden="true" />{{ t('Watch now') }}<span class="mx-sr"> {{ t('(opens in a new tab)') }}</span></a>
                        <a v-if="account.claim" class="mx-btn mx-btn-primary" :href="account.claim" target="_blank" rel="noopener noreferrer">{{ t('Finish setup') }}<ArrowUpRight :size="16" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span></a>
                        <a v-if="account.plex" class="mx-btn" href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer">{{ t('Open Plex invitations') }}<ArrowUpRight :size="16" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span></a>
                        <button v-if="account.renew" class="mx-btn" type="button" :disabled="renew.processing" @click="renew.post(account.renew, { preserveScroll: true })">{{ t('Get a new link') }}</button>
                        <button v-if="account.checkUrl" class="mx-btn" type="button" :disabled="check.processing" @click="check.post(account.checkUrl, { preserveScroll: true })">{{ t('Check access again') }}</button>
                        <a v-if="account.status !== 'active'" class="mx-btn" :href="account.helpUrl">{{ t('Get help') }}</a>
                        <button v-if="account.password" class="mx-btn" type="button" :disabled="renew.processing" @click="changePassword(account)"><KeyRound :size="16" aria-hidden="true" />{{ t('New password') }}</button>
                    </div>
                </article>
            </div>
            <MxEmpty v-else-if="accounts.length" :title="t('No matching servers')" />
            <MxEmpty v-else compact :icon="Server" :title="t('No media access yet')" :body="t('Open the invitation you received, or enter its code above.')" />
        </MxSection>

        <MxSection v-if="summary.groups.length || summary.requests !== null || urls.inviteFriend || urls.devices" :title="t('Membership')">
            <div class="mx-card acc-member">
                <dl class="mx-facts">
                    <div v-if="summary.groups.length"><dt>{{ t('Groups') }}</dt><dd>{{ summary.groups.join(', ') }}</dd></div>
                    <div v-if="summary.requests !== null"><dt>{{ t('Requests') }}</dt><dd>{{ summary.requests }}</dd></div>
                    <div v-if="summary.invites !== null"><dt>{{ t('Friend invitations left') }}</dt><dd>{{ summary.invites }}</dd></div>
                </dl>
                <div v-if="urls.inviteFriend || urls.devices" class="acc-actions">
                    <Link v-if="urls.inviteFriend" class="mx-btn mx-btn-quiet" :href="urls.inviteFriend">{{ t('Invite a friend') }}</Link>
                    <Link v-if="urls.devices" class="mx-btn mx-btn-quiet" :href="urls.devices">{{ t('My devices') }}</Link>
                </div>
            </div>
        </MxSection>

        <Deferred data="highlights">
            <template #fallback><MxSkeleton :lines="4" :label="t('Loading member activity…')" /></template>
            <AccessHighlights :data="highlights" :urls="urls" @attendance="attendance" />
        </Deferred>
        <MxNotice v-if="helpText" tone="info" :title="t('Getting started')">{{ helpText }}</MxNotice>

        <MxDialog :open="dialogOpen" :title="title" @close="dialogOpen = false">
            <form v-if="form" id="access-form" class="mx-form acc-form" @submit.prevent="save">
                <template v-if="mode === 'password'">
                    <label class="mx-field"><span>{{ t('New password') }}</span><input v-model="password.password" class="mx-input" type="password" minlength="10" autocomplete="new-password" required></label>
                    <label class="mx-field"><span>{{ t('Password again') }}</span><input v-model="password.password_confirmation" class="mx-input" type="password" autocomplete="new-password" required></label>
                </template>
                <template v-else-if="mode === 'link'">
                    <label class="mx-field"><span>{{ t('Server') }}</span><select v-model="link.server" required><option :value="null" disabled>{{ t('Choose a server') }}</option><option v-for="server in linkable" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label class="mx-field"><span>{{ t('User name on the server') }}</span><input v-model="link.username" class="mx-input" maxlength="100" required></label>
                    <label class="mx-field"><span>{{ t('Password on the server') }}</span><input v-model="link.password" class="mx-input" type="password" maxlength="200" autocomplete="current-password" required></label>
                </template>
                <label v-else class="mx-field"><span>{{ t('Note (optional)') }}</span><textarea v-model="extension.note" rows="3" maxlength="1000"></textarea></label>
                <ul v-if="form.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="dialogOpen = false">{{ t('Cancel') }}</button>
                <button v-if="form" class="mx-btn mx-btn-primary" type="submit" form="access-form" :disabled="form.processing">{{ mode === 'extension' ? t('Send request') : t('Save') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped>
.acc-expiry { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
.acc-grid { --mx-col: 22rem; }
.acc-filters { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 12rem); gap: .6rem; }
.acc-filters > * { min-width: 0; width: 100%; }
@media (max-width: 540px) { .acc-filters { grid-template-columns: minmax(0, 1fr); } }
.acc-card { display: grid; gap: .8rem; align-content: start; scroll-margin-top: 1rem; }
.acc-card:focus, .acc-card:target { outline: 2px solid var(--mx-accent); outline-offset: 3px; }
.acc-card.is-disabled { background: var(--mx-raised); }
.acc-card p, .acc-card h3 { margin: 0; }
.acc-head { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; }
.acc-name { display: grid; min-width: 0; overflow-wrap: anywhere; }
.acc-note { color: var(--mx-text); }
.acc-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
.acc-member { display: grid; gap: 1rem; }
.acc-form { max-width: none; }
</style>
