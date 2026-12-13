<script setup>
import { Deferred, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { KeyRound, LogIn, MonitorSmartphone } from '../../theme/icons.js';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import MxStatus from '../components/member/MxStatus.vue';
import MxTabs from '../components/member/MxTabs.vue';
import MxTicket from '../components/member/MxTicket.vue';
import MxToggle from '../components/member/MxToggle.vue';
import NotificationMatrix from '../components/member/NotificationMatrix.vue';
import MemberInbox from '../components/member/MemberInbox.vue';
import PushToggle from '../components/member/PushToggle.vue';
import TwoFactorPanel from '../components/member/TwoFactorPanel.vue';
import { locale, mark, t } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, account: Object, devices: Array, actions: Object,
    preferences: Object, discord: Object, push: Object, access: Object, security: Object, notice: String, summary: Object,
    watchStats: Object, requestAccess: Object, notifications: Object, sso: Object,
});
const page = usePage();
const effects = useForm({ visual_effects: page.props.themePreferences?.visualEffects !== false });
watch(() => page.props.themePreferences?.visualEffects, value => {
    effects.visual_effects = value !== false;
    effects.defaults({ visual_effects: effects.visual_effects });
});

const TABS = ['overview', 'profile', 'security', 'settings', 'membership'];
const tabs = computed(() => [
    { key: 'overview', label: t('Overview') },
    { key: 'profile', label: t('Profile') },
    { key: 'security', label: t('Security') },
    { key: 'settings', label: t('Settings') },
    { key: 'membership', label: t('Membership') },
]);
const tab = ref(props.security.adminSetup ? 'security' : 'overview');
function readTabHash() {
    const hash = window.location.hash.slice(1);
    if (TABS.includes(hash)) tab.value = hash;
    else if (hash === 'notifications') tab.value = 'settings';
}
onMounted(() => {
    readTabHash();
    window.addEventListener('hashchange', readTabHash);
});
onUnmounted(() => window.removeEventListener('hashchange', readTabHash));
watch(tab, value => { if (typeof window !== 'undefined') history.replaceState(history.state, '', `#${value}`); });

const details = useForm({ name: props.account.name, email: props.account.email, current_password: '', password: '', password_confirmation: '' });
const settings = useForm({ newsletter: props.preferences.newsletter, digest: props.preferences.digest, episodes: props.preferences.episodes });
const passwordAction = useForm({ password: '' });
const family = useForm({ server: props.access.familyServers[0]?.id ?? '', label: '', username: '', password: '' });
const pause = useForm({ days: Math.min(props.access.pauseDays, 30) });
const move = useForm({ from: props.access.moveFrom[0]?.id ?? '', to: '', password: '' });
const quickAction = useForm({ id: null });
const discordForm = useForm({});
const confirming = ref('');
const removing = ref(null);
const selected = computed(() => props.access.moveTo.find(server => server.id === move.to));
const needsPassword = computed(() => details.email !== props.account.email || !!details.password);
watch(() => props.account.email, email => { details.email = email; });

function save() {
    details.post(props.actions.update, { preserveScroll: true, onSuccess: () => details.reset('password', 'password_confirmation', 'current_password') });
}
function ask(action) {
    confirming.value = action;
    passwordAction.resetAndClearErrors();
}
function confirm() {
    passwordAction.post(props.actions[confirming.value], { preserveScroll: true, onSuccess: () => { confirming.value = ''; } });
}
function removeFamily() {
    quickAction.id = removing.value.id;
    quickAction.post(props.actions['remove-family'], { preserveScroll: true, onFinish: () => { removing.value = null; } });
}
function chooseLocale(event) {
    router.post(props.urls.locale, { locale: event.target.value }, { preserveScroll: true });
}

const REQUEST_STATES = {
    enabled: ['active', mark('You can send requests')],
    not_allowed: ['inactive', mark('Requests are not turned on for your account')],
    inactive: ['inactive', mark('Your membership is not active')],
    no_access: ['pending', mark('Waiting for active access to a server')],
    no_destination: ['unavailable', mark('No place to send requests to yet')],
    quota_exhausted: ['warn', mark('No requests left this week')],
};
const requestState = computed(() => REQUEST_STATES[props.requestAccess?.state] ?? ['info', props.requestAccess?.state ?? '']);
const notice = computed(() => props.notice || page.flash?.notice);
</script>

<template>
    <AppShell :title="t('My account')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('My account') }}</h1>
                <p>{{ account.email }}</p>
            </div>
            <div class="mx-head-actions"><Link class="mx-btn" :href="urls.access">{{ t('My access') }}</Link></div>
        </header>

        <MxNotice v-if="notice" tone="ok" :title="notice" role="status" />

        <MxTabs v-model="tab" :tabs="tabs" :label="t('Account sections')" />

        <!-- Overview -->
        <div v-show="tab === 'overview'" id="panel-overview" role="tabpanel" aria-labelledby="tab-overview" class="acc-panel">
            <MxTicket :title="summary.ends ? t('Member until :date', { date: summary.ends }) : t('Your membership has no end date.')" :tone="access.paused ? 'muted' : 'accent'">
                <p v-if="access.paused">{{ access.pausedUntil ? t('Your access is paused until :date', { date: access.pausedUntil }) : t('Your access is paused') }}</p>
                <p v-if="summary.groups.length">{{ t('Groups: :groups', { groups: summary.groups.join(', ') }) }}</p>
                <template #actions><Link class="mx-btn mx-btn-small" :href="urls.access">{{ t('Manage access') }}</Link></template>
            </MxTicket>
            <div class="mx-grid acc-profile-grid">
                <section v-if="requestAccess" class="mx-card acc-card" aria-labelledby="acc-requests">
                    <h2 id="acc-requests">{{ t('Requests') }}</h2>
                    <MxStatus class="acc-request-status" :status="requestState[0]" :label="t(requestState[1])" />
                    <dl v-if="requestAccess.allowed" class="mx-facts">
                        <div><dt>{{ t('Weekly limit') }}</dt><dd>{{ requestAccess.limit ?? t('No limit') }}</dd></div>
                        <div v-if="requestAccess.limit !== null"><dt>{{ t('Left this week') }}</dt><dd>{{ requestAccess.remaining }}</dd></div>
                    </dl>
                    <p v-if="requestAccess.seerr" class="mx-muted mx-small">{{ t('Requests go through Seerr, which checks your linked account when you send one.') }}</p>
                    <Link v-if="urls.requests" class="mx-btn mx-btn-small" :href="urls.requests">{{ t('Open requests') }}</Link>
                </section>
                <section class="mx-card acc-card" aria-labelledby="acc-watch">
                    <h2 id="acc-watch">{{ t('Watch time') }}</h2>
                    <Deferred data="watchStats">
                        <template #fallback><MxSkeleton :lines="3" /></template>
                        <dl v-if="watchStats" class="mx-facts">
                            <div><dt>{{ t('Last 7 days') }}</dt><dd>{{ t(':hours h', { hours: watchStats.hours7 }) }}</dd></div>
                            <div><dt>{{ t('Last 30 days') }}</dt><dd>{{ t(':hours h', { hours: watchStats.hours30 }) }}</dd></div>
                            <div><dt>{{ t('Plays') }}</dt><dd>{{ watchStats.plays30 }}</dd></div>
                            <div v-if="watchStats.top" class="acc-full-row"><dt>{{ t('Most watched') }}</dt><dd>{{ watchStats.top }}</dd></div>
                        </dl>
                        <p v-else class="mx-muted mx-small">{{ t('No viewing history from your servers yet.') }}</p>
                    </Deferred>
                    <Link class="mx-btn mx-btn-small" :href="urls.stats">{{ t('Statistics') }}</Link>
                </section>
            </div>
        </div>

        <!-- Profile -->
        <div v-show="tab === 'profile'" id="panel-profile" role="tabpanel" aria-labelledby="tab-profile" class="acc-panel">
            <section class="mx-card" aria-labelledby="acc-details">
                <h2 id="acc-details">{{ t('Your details') }}</h2>
                <form class="mx-form acc-form" @submit.prevent="save">
                    <label class="mx-field"><span>{{ t('Name') }}</span><input v-model.trim="details.name" class="mx-input" maxlength="100" required autocomplete="name" :aria-invalid="details.errors.name ? 'true' : undefined"></label>
                    <label class="mx-field"><span>{{ t('Email') }}</span><input v-model.trim="details.email" class="mx-input" maxlength="190" type="email" required autocomplete="email" :aria-invalid="details.errors.email ? 'true' : undefined">
                        <span class="mx-hint">{{ t('A new address is used once you confirm it from the email we send.') }}</span>
                    </label>
                    <fieldset class="acc-fieldset">
                        <legend>{{ t('Change password') }}</legend>
                        <div class="mx-form-row">
                            <label class="mx-field"><span>{{ t('New password') }}</span><input v-model="details.password" class="mx-input" type="password" minlength="10" autocomplete="new-password"><span class="mx-hint">{{ t('At least 10 characters, with letters and numbers.') }}</span></label>
                            <label class="mx-field"><span>{{ t('Repeat new password') }}</span><input v-model="details.password_confirmation" class="mx-input" type="password" minlength="10" autocomplete="new-password"></label>
                        </div>
                    </fieldset>
                    <label v-if="needsPassword || details.errors.current_password" class="mx-field"><span>{{ t('Current password') }}</span>
                        <input v-model="details.current_password" class="mx-input" type="password" autocomplete="current-password" required :aria-invalid="details.errors.current_password ? 'true' : undefined">
                        <span class="mx-hint">{{ t('Needed to change your email or password.') }}</span>
                    </label>
                    <ul v-if="details.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in details.errors" :key="field">{{ error }}</li></ul>
                    <div><button class="mx-btn mx-btn-primary" :disabled="details.processing">{{ t('Save details') }}</button></div>
                </form>
            </section>
        </div>

        <!-- Security -->
        <div v-show="tab === 'security'" id="panel-security" role="tabpanel" aria-labelledby="tab-security" class="acc-panel">
            <TwoFactorPanel :enabled="account.twoFactor" :security="security" />
            <section v-if="sso" class="mx-card acc-card" aria-labelledby="acc-sso">
                <div class="mx-section-head">
                    <h3 id="acc-sso" class="acc-icon-title"><LogIn data-icon-role="navigation" aria-hidden="true" />{{ t('Single sign-on') }}</h3>
                    <MxStatus :status="sso.linked ? 'active' : 'inactive'" :label="sso.linked ? t('Linked') : t('Not linked')" />
                </div>
                <p class="mx-muted">{{ sso.linked ? t('You can sign in with “:label”.', { label: sso.label }) : t('Use “:label” on the sign-in page once with this email address to link it.', { label: sso.label }) }}</p>
            </section>
            <section class="mx-card acc-card" aria-labelledby="acc-devices">
                <h3 id="acc-devices" class="acc-icon-title"><MonitorSmartphone data-icon-role="navigation" aria-hidden="true" />{{ t('Where you are signed in') }}</h3>
                <ul v-if="devices.length" class="mx-list">
                    <li v-for="(device, index) in devices" :key="index">
                        <div class="mx-list-main"><strong>{{ device.name }}</strong><span class="mx-muted mx-small">{{ device.ip }}, {{ device.active }}</span></div>
                        <MxStatus v-if="device.current" status="ok" :label="t('This browser')" />
                    </li>
                </ul>
                <p v-else class="mx-muted mx-small">{{ t('No other browsers to show.') }}</p>
                <div><button class="mx-btn mx-btn-small" type="button" @click="ask('sessions')"><KeyRound data-icon-role="action" aria-hidden="true" />{{ t('Sign out everywhere else') }}</button></div>
            </section>
        </div>

        <!-- Settings -->
        <div v-show="tab === 'settings'" id="panel-settings" role="tabpanel" aria-labelledby="tab-settings" class="acc-panel">
            <section v-if="urls.locale && Object.keys(page.props.locales ?? {}).length > 1" class="mx-card" aria-labelledby="acc-language">
                <h2 id="acc-language">{{ t('Language') }}</h2>
                <label class="mx-field acc-form"><span>{{ t('Language for your pages and emails') }}</span>
                    <select :value="locale()" @change="chooseLocale">
                        <option v-for="(name, code) in page.props.locales" :key="code" :value="code" :lang="code">{{ name }}</option>
                    </select>
                </label>
            </section>
            <section class="mx-card acc-card" aria-labelledby="acc-visual-effects">
                <h2 id="acc-visual-effects">{{ t('Visual effects') }}</h2>
                <p class="mx-muted">{{ t('Choose whether to see seasonal decorations and invitation celebrations on your account.') }}</p>
                <form v-if="page.props.themePreferences?.saveUrl" class="acc-toggles" @submit.prevent="effects.post(page.props.themePreferences.saveUrl, { preserveScroll: true, onSuccess: () => effects.defaults() })">
                    <MxToggle v-model="effects.visual_effects" :label="t('Show visual effects')" />
                    <div><button class="mx-btn mx-btn-small" :disabled="effects.processing || !effects.isDirty">{{ t('Save') }}</button></div>
                </form>
            </section>
            <MemberInbox :notifications="notifications" />
            <section class="mx-card" aria-labelledby="acc-notify">
                <h2 id="acc-notify">{{ t('What you hear about, and where') }}</h2>
                <NotificationMatrix :notifications="notifications" />
            </section>
            <section v-if="push || discord" class="mx-card acc-card" aria-labelledby="acc-channels">
                <h2 id="acc-channels">{{ t('Channels') }}</h2>
                <PushToggle v-if="push" :push="push" />
                <div v-if="discord" class="acc-row">
                    <div class="mx-list-main">
                        <strong>{{ t('Discord') }}</strong>
                        <span class="mx-muted mx-small">{{ discord.linked ? t('Linked as :name', { name: discord.username }) : t('Link Discord to get messages there.') }}</span>
                    </div>
                    <button v-if="discord.linked" class="mx-btn mx-btn-small" type="button" :disabled="discordForm.processing" @click="discordForm.post(discord.disconnect)">{{ t('Unlink Discord') }}</button>
                    <a v-else class="mx-btn mx-btn-small mx-btn-primary" :href="discord.connect">{{ t('Link Discord') }}</a>
                </div>
            </section>
            <section v-if="preferences.mail || preferences.episodeAlerts" class="mx-card acc-card" aria-labelledby="acc-mails">
                <h2 id="acc-mails">{{ t('Regular emails') }}</h2>
                <form class="acc-toggles" @submit.prevent="settings.post(actions.preferences, { preserveScroll: true })">
                    <MxToggle v-if="preferences.mail" v-model="settings.digest" :label="t('Weekly email with what is new')" />
                    <MxToggle v-if="preferences.mail" v-model="settings.newsletter" :label="t('Newsletter')" />
                    <MxToggle v-if="preferences.episodeAlerts" v-model="settings.episodes" :label="t('Messages about new episodes of your shows')" />
                    <div><button class="mx-btn mx-btn-small" :disabled="settings.processing || !settings.isDirty">{{ t('Save') }}</button></div>
                </form>
            </section>
        </div>

        <!-- Membership -->
        <div v-show="tab === 'membership'" id="panel-membership" role="tabpanel" aria-labelledby="tab-membership" class="acc-panel">
            <MxNotice v-if="quickAction.errors.action" tone="fail" :title="quickAction.errors.action" />
            <section v-if="access.paused || access.canPause" class="mx-card acc-card" aria-labelledby="acc-pause">
                <h2 id="acc-pause">{{ t('Take a break') }}</h2>
                <template v-if="access.paused">
                    <p>{{ access.pausedUntil ? t('Your access is paused until :date', { date: access.pausedUntil }) : t('Your access is paused') }}</p>
                    <div><button class="mx-btn mx-btn-primary" :disabled="quickAction.processing" @click="quickAction.post(actions.resume)">{{ t('Resume access now') }}</button></div>
                </template>
                <form v-else class="mx-form acc-form" @submit.prevent="pause.post(actions.pause)">
                    <p class="mx-muted">{{ t('Pause your access for a while and keep your place. It starts again by itself.') }}</p>
                    <label class="mx-field"><span>{{ t('Days') }}</span><input v-model.number="pause.days" class="mx-input" type="number" min="1" :max="access.pauseDays" required><span class="mx-hint">{{ t('Up to :days days.', { days: access.pauseDays }) }}</span></label>
                    <ul v-if="pause.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in pause.errors" :key="field">{{ error }}</li></ul>
                    <div><button class="mx-btn" :disabled="pause.processing">{{ t('Pause access') }}</button></div>
                </form>
            </section>
            <section v-if="access.moveFrom.length && access.moveTo.length" class="mx-card acc-card" aria-labelledby="acc-move">
                <h2 id="acc-move">{{ t('Move to another server') }}</h2>
                <p class="mx-muted">{{ t('Your old media account is removed. Your viewing history stays on the old server.') }}</p>
                <form class="mx-form acc-form" @submit.prevent="move.post(actions.move, { onSuccess: () => move.reset('password') })">
                    <label class="mx-field"><span>{{ t('From') }}</span><select v-model="move.from" required><option v-for="server in access.moveFrom" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label class="mx-field"><span>{{ t('To') }}</span><select v-model="move.to" required><option value="" disabled>{{ t('Choose a server') }}</option><option v-for="server in access.moveTo" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label v-if="selected?.needsPassword" class="mx-field"><span>{{ t('Password for the new server') }}</span><input v-model="move.password" class="mx-input" type="password" minlength="10" autocomplete="new-password" required></label>
                    <ul v-if="move.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in move.errors" :key="field">{{ error }}</li></ul>
                    <div><button class="mx-btn" :disabled="move.processing">{{ t('Move access') }}</button></div>
                </form>
            </section>
            <section v-if="access.familyServers.length || access.extraUsers.length" class="mx-card acc-card" aria-labelledby="acc-family">
                <h2 id="acc-family">{{ t('Family accounts') }}</h2>
                <ul v-if="access.extraUsers.length" class="mx-list">
                    <li v-for="extra in access.extraUsers" :key="extra.id">
                        <div class="mx-list-main"><strong>{{ extra.label }}</strong><span class="mx-muted mx-small">{{ extra.username }}, {{ extra.server }}, {{ extra.status }}</span></div>
                        <button class="mx-btn mx-btn-small mx-btn-danger" type="button" :disabled="quickAction.processing" @click="removing = extra">{{ t('Remove') }}</button>
                    </li>
                </ul>
                <details v-if="access.familyServers.length" class="acc-details">
                    <summary>{{ t('Add a family account') }}</summary>
                    <form class="mx-form acc-form" @submit.prevent="family.post(actions.family, { preserveScroll: true, onSuccess: () => family.reset('label', 'username', 'password') })">
                        <p class="mx-muted mx-small">{{ t('You can add :count more.', { count: access.remaining }) }}</p>
                        <label class="mx-field"><span>{{ t('Server') }}</span><select v-model="family.server" required><option v-for="server in access.familyServers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                        <label class="mx-field"><span>{{ t('Name') }}</span><input v-model.trim="family.label" class="mx-input" maxlength="60" required></label>
                        <label class="mx-field"><span>{{ t('Username') }}</span><input v-model.trim="family.username" class="mx-input" minlength="3" maxlength="32" required autocomplete="off"></label>
                        <label class="mx-field"><span>{{ t('Password') }}</span><input v-model="family.password" class="mx-input" type="password" minlength="10" autocomplete="new-password" required></label>
                        <ul v-if="family.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in family.errors" :key="field">{{ error }}</li></ul>
                        <div><button class="mx-btn mx-btn-primary" :disabled="family.processing">{{ t('Create family account') }}</button></div>
                    </form>
                </details>
            </section>
            <section v-if="!account.admin" class="mx-card acc-card acc-danger" aria-labelledby="acc-delete">
                <h2 id="acc-delete">{{ t('Delete account') }}</h2>
                <p class="mx-muted">{{ t('This removes your Clubarr account and your access to the media servers. It cannot be undone.') }}</p>
                <div><button class="mx-btn mx-btn-danger" type="button" @click="ask('delete')">{{ t('Delete my account') }}</button></div>
            </section>
        </div>

        <MxDialog :open="!!confirming" :title="confirming === 'delete' ? t('Delete your account?') : t('Sign out everywhere else?')" @close="confirming = ''">
            <form id="acc-confirm" class="mx-form" @submit.prevent="confirm">
                <p v-if="confirming === 'delete'">{{ t('Your account and your access to the media servers are removed.') }}</p>
                <label class="mx-field"><span>{{ t('Current password') }}</span><input v-model="passwordAction.password" class="mx-input" type="password" autocomplete="current-password" required></label>
                <ul v-if="passwordAction.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in passwordAction.errors" :key="field">{{ error }}</li></ul>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="confirming = ''">{{ t('Cancel') }}</button>
                <button form="acc-confirm" class="mx-btn" :class="confirming === 'delete' ? 'mx-btn-danger' : 'mx-btn-primary'" :disabled="passwordAction.processing">
                    {{ confirming === 'delete' ? t('Delete my account') : t('Sign out everywhere else') }}
                </button>
            </template>
        </MxDialog>

        <MxDialog :open="!!removing" :title="t('Remove this family account?')" @close="removing = null">
            <p v-if="removing">{{ t('The account :name on :server is removed.', { name: removing.label, server: removing.server }) }}</p>
            <template #actions>
                <button type="button" class="mx-btn" @click="removing = null">{{ t('Cancel') }}</button>
                <button type="button" class="mx-btn mx-btn-danger" :disabled="quickAction.processing" @click="removeFamily">{{ t('Remove') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/MemberProfile.css"></style>
