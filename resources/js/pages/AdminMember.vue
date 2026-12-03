<script setup>
import { Deferred, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, member: Object, groups: Array, canChangeRole: Boolean, saveUrl: String, accessUrl: String, accounts: Array, events: Array, source: Object, watchStats: Object });
const page = usePage();
const record = props.member;
const form = useForm({ name: record?.name ?? '', email: record?.email ?? '', password: '', is_admin: record?.is_admin ?? false, admin_role: record?.admin_role ?? 'admin', ends: record?.ends ?? '', max_streams: record?.max_streams ?? null, seerr_access: record?.seerr_access ?? false, request_limit: record?.request_limit ?? null, admin_note: record?.admin_note ?? '', groups: record?.groups ?? [] });
const access = useForm({ enabled: false });
const selections = Object.fromEntries(props.accounts.map(account => [account.id, useForm({ all: account.all, libraries: account.selected })]));

function changeAccess() {
    access.enabled = props.member.disabled;
    if (access.enabled || window.confirm('Disable this member’s access on all media servers?')) access.post(props.accessUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="member?.name ?? 'New account'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><Link class="text-link" :href="urls.members"><ArrowLeft :size="16" /> Members</Link><h1>{{ member?.name ?? 'New account' }}</h1></div>
            <button type="button" class="button secondary" v-if="member && !member.is_admin" :disabled="access.processing" @click="changeAccess">{{ member.disabled ? 'Enable access' : 'Disable access' }}</button>
        </header>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section v-if="member" class="surface section">
            <h2>Membership</h2>
            <ul class="lines">
                <li><span>Joined</span><strong>{{ member.joined }}</strong></li>
                <li v-if="member.lastSignIn"><span>Last sign-in</span><strong>{{ member.lastSignIn }}</strong></li>
                <li v-if="member.lastWatched"><span>Last watched</span><strong>{{ member.lastWatched }}</strong></li>
                <li v-if="source"><span>Invitation</span><Link class="text-link" :href="source.url">{{ source.name }}{{ source.creator ? ' · ' + source.creator : '' }}</Link></li>
                <li v-if="member.groupNames.length"><span>Groups</span><strong>{{ member.groupNames.join(', ') }}</strong></li>
            </ul>
        </section>
        <section class="surface section">
            <h2>Account details</h2>
            <form class="settings-form" @submit.prevent="form.post(saveUrl, { preserveScroll: true, onFinish: () => form.reset('password') })">
                <div class="form-grid">
                    <label>Name<input v-model.trim="form.name" required maxlength="100"></label>
                    <label>Email<input v-model.trim="form.email" type="email" required maxlength="190"></label>
                </div>
                <label v-if="!member">Password<input v-model="form.password" type="password" minlength="12" autocomplete="new-password" required></label>
                <fieldset v-if="canChangeRole" class="server-option">
                    <legend>Role</legend>
                    <label class="checkbox-label"><input v-model="form.is_admin" type="checkbox"> Admin account</label>
                    <label v-if="form.is_admin">Admin rights<select v-model="form.admin_role"><option value="admin">Full admin</option><option value="moderator">Moderator</option></select></label>
                </fieldset>
                <template v-if="member">
                    <div class="form-grid">
                        <label>Access ends<input v-model="form.ends" type="datetime-local"></label>
                        <label>Concurrent streams<input v-model.number="form.max_streams" type="number" min="1" max="50" placeholder="Unlimited"></label>
                    </div>
                    <label class="checkbox-label"><input v-model="form.seerr_access" type="checkbox"> Allow requests</label>
                    <label v-if="form.seerr_access">Requests per week<input v-model.number="form.request_limit" type="number" min="0" max="1000" placeholder="Unlimited"></label>
                    <fieldset v-if="groups.length" class="server-option"><legend>Groups</legend><label v-for="group in groups" :key="group.id" class="checkbox-label"><input v-model="form.groups" type="checkbox" :value="group.id"> {{ group.name }}</label></fieldset>
                    <label>Private admin note<textarea v-model="form.admin_note" maxlength="5000" rows="3"></textarea></label>
                </template>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
                <button class="button primary" :disabled="form.processing">{{ member ? 'Save member' : 'Create account' }}</button>
            </form>
        </section>
        <section v-if="member" class="surface section">
            <h2>Media server access</h2>
            <p v-if="!accounts.length" class="muted">No server accounts.</p>
            <div v-for="account in accounts" :key="account.id" class="server-option">
                <h3>{{ account.name }}</h3><p class="muted">{{ account.user }} · {{ account.status }}</p>
                <form v-if="account.saveUrl" class="settings-form" @submit.prevent="selections[account.id].post(account.saveUrl, { preserveScroll: true })">
                    <label class="checkbox-label"><input v-model="selections[account.id].all" type="checkbox"> All libraries</label>
                    <div v-if="!selections[account.id].all" class="library-list">
                        <label v-for="library in account.libraries" :key="library.external_id"><input v-model="selections[account.id].libraries" type="checkbox" :value="library.external_id"> {{ library.name }}</label>
                    </div>
                    <p v-if="selections[account.id].errors.libraries" class="errors" role="alert">{{ selections[account.id].errors.libraries }}</p>
                    <button class="button secondary" :disabled="selections[account.id].processing">Save libraries</button>
                </form>
            </div>
        </section>
        <Deferred v-if="watchStats !== null" data="watchStats">
            <template #fallback><p class="muted" role="status">Loading viewing history…</p></template>
            <section v-if="watchStats" class="surface section">
                <h2>Viewing history</h2>
                <ul class="lines">
                    <li><span>Hours watched, last 7 days</span><strong>{{ watchStats.hours7 }}</strong></li>
                    <li><span>Hours watched, last 30 days</span><strong>{{ watchStats.hours30 }}</strong></li>
                    <li><span>Plays, last 30 days</span><strong>{{ watchStats.plays30 }}</strong></li>
                </ul>
            </section>
        </Deferred>
        <div v-if="member" class="dashboard-grid">
            <section class="surface section"><h2>Recent requests</h2><ul v-if="member.requests.length" class="lines"><li v-for="entry in member.requests" :key="entry.id"><strong>{{ entry.title }}</strong><span class="pill">{{ entry.status }}</span></li></ul><p v-else class="muted">No requests.</p></section>
            <section class="surface section"><h2>Recent activity</h2><ul v-if="events.length" class="lines"><li v-for="entry in events" :key="entry.id"><strong>{{ entry.action }}</strong><span class="muted">{{ entry.when }}</span></li></ul><p v-else class="muted">No recent activity.</p></section>
        </div>
    </AppShell>
</template>
