<script setup>
import { Deferred, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import ProfilePush from '../components/ProfilePush.vue';
import ProfileTwoFactor from '../components/ProfileTwoFactor.vue';
import RequestAccess from '../components/RequestAccess.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, account: Object, devices: Array, actions: Object,
    preferences: Object, discord: Object, push: Object, access: Object, security: Object, notice: String, summary: Object, watchStats: Object, requestAccess: Object });
const page = usePage();
const details = useForm({ name: props.account.name, email: props.account.email, current_password: '', password: '', password_confirmation: '' });
const settings = useForm({ newsletter: props.preferences.newsletter, digest: props.preferences.digest, episodes: props.preferences.episodes });
const passwordAction = useForm({ password: '' });
const family = useForm({ server: props.access.familyServers[0]?.id ?? '', label: '', username: '', password: '' });
const pause = useForm({ days: Math.min(props.access.pauseDays, 30) });
const move = useForm({ from: props.access.moveFrom[0]?.id ?? '', to: '', password: '' });
const quickAction = useForm({ id: null });
const discordForm = useForm({});
const confirmation = ref(null);
const pending = ref('');
const selected = computed(() => props.access.moveTo.find(server => server.id === move.to));

watch(() => props.account.email, email => { details.email = email; });

function save() {
    details.post(props.actions.update, { preserveScroll: true, onSuccess: () => details.reset('password', 'password_confirmation', 'current_password') });
}

function ask(action) {
    pending.value = action;
    passwordAction.resetAndClearErrors();
    confirmation.value.showModal();
}

function confirm() {
    passwordAction.post(props.actions[pending.value], { preserveScroll: true, onSuccess: () => confirmation.value?.close() });
}

function remove(extra) {
    if (!window.confirm(`Remove ${extra.label}'s account from ${extra.server}?`)) return;
    quickAction.id = extra.id;
    quickAction.post(props.actions['remove-family'], { preserveScroll: true });
}
</script>

<template>
    <AppShell title="My account" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>My account</h1>
            <Link class="button secondary" :href="urls.access">My access</Link>
        </header>
        <p v-if="notice || page.flash.notice" class="surface section" role="status">{{ notice || page.flash.notice }}</p>
        <ProfileTwoFactor v-if="security.adminSetup" :enabled="account.twoFactor" :security="security" />
        <section class="surface section">
            <h2>Account details</h2>
            <form class="public-form profile-form" @submit.prevent="save">
                <label>Name<input v-model.trim="details.name" maxlength="100" required autocomplete="name"></label>
                <label>Email<input v-model.trim="details.email" maxlength="190" type="email" required autocomplete="email"></label>
                <details :open="details.email !== account.email || !!details.password || !!details.errors.current_password">
                    <summary>Password and email confirmation</summary>
                    <div class="public-form">
                        <label>Current password<input v-model="details.current_password" type="password" autocomplete="current-password"></label>
                        <label>New password (optional)<input v-model="details.password" type="password" minlength="10" autocomplete="new-password"></label>
                        <label>Confirm new password<input v-model="details.password_confirmation" type="password" minlength="10" autocomplete="new-password"></label>
                    </div>
                </details>
                <ul v-if="details.hasErrors" class="errors" role="alert"><li v-for="(error, field) in details.errors" :key="field">{{ error }}</li></ul>
                <button class="button primary" :disabled="details.processing">Save account</button>
            </form>
        </section>
        <RequestAccess :access="requestAccess" :url="urls.requests" />
        <ProfileTwoFactor v-if="!security.adminSetup" :enabled="account.twoFactor" :security="security" />
        <section class="surface section">
            <h2>Signed-in browsers</h2>
            <ul v-if="devices.length" class="lines">
                <li v-for="(device, index) in devices" :key="index">
                    <div><strong>{{ device.name }}</strong><span>{{ device.ip }} · {{ device.active }}</span></div>
                    <span v-if="device.current" class="pill good">This browser</span>
                </li>
            </ul>
            <p v-else class="muted">No browser records to display.</p>
            <button class="button secondary" type="button" @click="ask('sessions')">Sign out everywhere else</button>
        </section>
        <section v-if="preferences.mail || preferences.episodeAlerts" id="settings" class="surface section">
            <h2>Notification preferences</h2>
            <form class="public-form" @submit.prevent="settings.post(actions.preferences, { preserveScroll: true })">
                <label v-if="preferences.mail" class="profile-check"><input v-model="settings.digest" type="checkbox"> Weekly email with what’s new</label>
                <label v-if="preferences.mail" class="profile-check"><input v-model="settings.newsletter" type="checkbox"> Newsletter</label>
                <label v-if="preferences.episodeAlerts" class="profile-check"><input v-model="settings.episodes" type="checkbox"> Messages for new episodes</label>
                <button class="button secondary" :disabled="settings.processing">Save preferences</button>
            </form>
        </section>
        <section v-if="discord" class="surface section">
            <h2>Discord</h2>
            <template v-if="discord.linked">
                <p>Linked as {{ discord.username }}</p>
                <button class="button secondary" type="button" :disabled="discordForm.processing" @click="discordForm.post(discord.disconnect)">Unlink Discord</button>
            </template>
            <a v-else class="button secondary" :href="discord.connect">Link Discord</a>
        </section>
        <ProfilePush v-if="push" :push="push" />
        <section v-if="access.familyServers.length || access.extraUsers.length" class="surface section">
            <h2>Family accounts</h2>
            <ul v-if="access.extraUsers.length" class="lines">
                <li v-for="extra in access.extraUsers" :key="extra.id">
                    <div><strong>{{ extra.label }}</strong><span>{{ extra.username }} · {{ extra.server }} · {{ extra.status }}</span></div>
                    <button class="button secondary" :disabled="quickAction.processing" @click="remove(extra)">Remove</button>
                </li>
            </ul>
            <details v-if="access.familyServers.length">
                <summary>Add a family account</summary>
                <form class="public-form profile-form" @submit.prevent="family.post(actions.family, { preserveScroll: true, onSuccess: () => family.reset('label', 'username', 'password') })">
                    <label>Server<select v-model="family.server" required><option v-for="server in access.familyServers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label>Name<input v-model.trim="family.label" maxlength="60" required></label>
                    <label>Username<input v-model.trim="family.username" minlength="3" maxlength="32" required></label>
                    <label>Password<input v-model="family.password" type="password" minlength="10" autocomplete="new-password" required></label>
                    <ul v-if="family.hasErrors" class="errors" role="alert"><li v-for="(error, field) in family.errors" :key="field">{{ error }}</li></ul>
                    <button class="button primary" :disabled="family.processing">Create family account</button>
                </form>
            </details>
        </section>
        <section v-if="access.paused || access.canPause" class="surface section">
            <h2>Pause access</h2>
            <template v-if="access.paused">
                <p>Access is paused<span v-if="access.pausedUntil"> until {{ access.pausedUntil }}</span>.</p>
                <button class="button secondary" :disabled="quickAction.processing" @click="quickAction.post(actions.resume)">Resume access</button>
            </template>
            <form v-else class="public-form profile-form" @submit.prevent="pause.post(actions.pause)">
                <label>Days<input v-model.number="pause.days" type="number" min="1" :max="access.pauseDays" required></label>
                <ul v-if="pause.hasErrors" class="errors" role="alert"><li v-for="(error, field) in pause.errors" :key="field">{{ error }}</li></ul>
                <button class="button secondary" :disabled="pause.processing">Pause access</button>
            </form>
        </section>
        <section v-if="access.moveFrom.length && access.moveTo.length" class="surface section">
            <h2>Move to another server</h2>
            <p class="muted">Your old media account will be removed. Viewing history stays with the old server.</p>
            <form class="public-form profile-form" @submit.prevent="move.post(actions.move, { onSuccess: () => move.reset('password') })">
                <label>Current server<select v-model="move.from" required><option v-for="server in access.moveFrom" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                <label>New server<select v-model="move.to" required><option value="" disabled>Choose a server</option><option v-for="server in access.moveTo" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                <label v-if="selected?.needsPassword">Password for the new server<input v-model="move.password" type="password" minlength="10" autocomplete="new-password" required></label>
                <ul v-if="move.hasErrors" class="errors" role="alert"><li v-for="(error, field) in move.errors" :key="field">{{ error }}</li></ul>
                <button class="button secondary" :disabled="move.processing">Move access</button>
            </form>
        </section>
        <p v-if="quickAction.errors.action" class="errors" role="alert">{{ quickAction.errors.action }}</p>
        <section class="surface section">
            <h2>Membership</h2>
            <p v-if="summary.ends">Access until {{ summary.ends }}</p>
            <p v-if="summary.groups.length" class="muted">{{ summary.groups.join(' · ') }}</p>
            <Link class="text-link" :href="urls.access">Manage server access</Link>
        </section>
        <section class="surface section">
            <h2>Viewing statistics</h2>
            <Deferred data="watchStats">
                <template #fallback><p class="muted" role="status">Loading viewing history…</p></template>
                <ul v-if="watchStats" class="lines">
                    <li><span>Watch time, 7 days</span><strong>{{ watchStats.hours7 }} h</strong></li>
                    <li><span>Watch time, 30 days</span><strong>{{ watchStats.hours30 }} h</strong></li>
                    <li><span>Plays, 30 days</span><strong>{{ watchStats.plays30 }}</strong></li>
                    <li v-if="watchStats.top"><span>Most watched</span><strong>{{ watchStats.top }}</strong></li>
                </ul>
                <p v-else class="muted">No viewing history available.</p>
            </Deferred>
            <Link class="text-link" :href="urls.stats">Open my statistics</Link>
        </section>
        <section v-if="!account.admin" class="surface section">
            <h2>Delete account</h2>
            <p class="muted">This removes your Clubarr account and your access to media servers.</p>
            <button class="button secondary" type="button" @click="ask('delete')">Delete my account</button>
        </section>
        <dialog ref="confirmation" class="surface editor" aria-labelledby="profile-confirmation">
            <form @submit.prevent="confirm">
                <h2 id="profile-confirmation">{{ pending === 'delete' ? 'Delete your account?' : 'Sign out everywhere else?' }}</h2>
                <label>Current password<input v-model="passwordAction.password" type="password" autocomplete="current-password" required></label>
                <ul v-if="passwordAction.hasErrors" class="errors" role="alert"><li v-for="(error, field) in passwordAction.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="confirmation.close()">Cancel</button>
                    <button class="button primary" :disabled="passwordAction.processing">Confirm</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.profile-form { max-width: 32rem; }
.public-form .profile-check { display: flex; align-items: center; gap: .45rem; }
</style>
