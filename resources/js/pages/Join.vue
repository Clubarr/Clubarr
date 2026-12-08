<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Server, Ticket, ShieldCheck } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxJoinProgress from '../components/member/MxJoinProgress.vue';
import PublicShell from '../components/PublicShell.vue';
import { t, tc } from '../support/i18n.js';

const props = defineProps({ invitation: Object, posters: Array, problem: String, waitlistUrl: String, renewUrl: String, codeUrl: String, loginUrl: String });
const page = usePage();
const cover = ref(props.invitation && !props.invitation.confirmOwn && (props.invitation.plex?.pending || props.invitation.plex?.name) ? props.invitation.guides.length + 1 : 0);
const stageHeading = ref(null);
const enter = useForm({ code: '' });
const renew = useForm({ name: '', email: '', message: '' });
const adminChoice = useForm({});
const form = useForm({ name: '', email: '', username: '', password: '', password_confirmation: '', plex_account: '', existing: false, existing_username: '', existing_password: '', newsletter: false });
const renewal = ref(null);
const plexName = ref(props.invitation?.plex?.name);
const plexWaiting = ref(props.invitation?.plex?.pending ?? false);
const plexError = ref('');
let popup;
let poll;
const final = computed(() => (props.invitation?.guides.length ?? 0) + 1);
const guide = computed(() => props.invitation?.guides[cover.value - 1]);
const needsUsername = computed(() => props.invitation.needsUsername > (form.existing ? props.invitation.linkable.length : 0));
const needsPassword = computed(() => !props.invitation.member || needsUsername.value);

async function goTo(index) {
    if (form.processing) return;
    cover.value = Math.max(0, Math.min(index, final.value));
    await nextTick();
    stageHeading.value?.focus();
}

function send() {
    if (form.processing) return;
    form.post(props.invitation.storeUrl, {
        onError: async () => {
            form.reset('password', 'password_confirmation', 'existing_password');
            await nextTick();
            stageHeading.value?.focus();
        },
    });
}

function requestNew() {
    renew.post(props.renewUrl, { onSuccess: () => { renew.reset(); renewal.value.close(); } });
}

async function askPlex(url) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken } });
}

function stopPlex() {
    clearTimeout(poll);
    plexWaiting.value = false;
}

async function checkPlex() {
    if (!plexWaiting.value || !props.invitation?.plex) return;
    try {
        const response = await askPlex(props.invitation.plex.checkUrl);
        if (!plexWaiting.value) return;
        if (response.status === 404 || response.status === 419 || response.status === 429) {
            plexError.value = t('Plex sign-in could not be completed. Start again or enter your Plex account below.');
            stopPlex();
            return;
        }
        if (response.ok) {
            const result = await response.json();
            if (result.name) {
                plexName.value = result.name;
                popup?.close();
                stopPlex();
                return;
            }
        }
    } catch {
        // A temporary connection failure can recover on the next check.
    }
    if (plexWaiting.value) poll = setTimeout(checkPlex, 3000);
}

async function startPlex() {
    stopPlex();
    plexError.value = '';
    popup = window.open('about:blank', 'clubarr-plex', 'width=600,height=720');
    try {
        const response = await askPlex(props.invitation.plex.startUrl);
        if (!response.ok) throw new Error();
        const result = await response.json();
        if (!popup) {
            window.location.assign(result.url);
            return;
        }
        popup.location = result.url;
        plexWaiting.value = true;
        poll = setTimeout(checkPlex, 3000);
    } catch {
        popup?.close();
        plexError.value = t('Plex sign-in could not start. Try again or enter your Plex account below.');
    }
}

watch(() => props.invitation?.plex?.name, name => { if (name) plexName.value = name; });
onMounted(() => { if (plexWaiting.value) poll = setTimeout(checkPlex, 1000); });
onUnmounted(stopPlex);
</script>

<template>
    <PublicShell :title="invitation ? t('You’re invited!') : t('Join with an invitation')" wide>
        <template v-if="!invitation">
            <div aria-live="polite">
                <MxNotice v-if="problem" tone="warn">{{ problem }}</MxNotice>
                <MxNotice v-if="page.flash.renewed" tone="ok">{{ t('Thanks. We will email you if a new link is approved.') }}</MxNotice>
            </div>
            <p v-if="waitlistUrl"><a class="mx-link" :href="waitlistUrl">{{ t('Join the waiting list') }}</a></p>
            <form class="mx-form" @submit.prevent="enter.post(codeUrl)">
                <div class="mx-field">
                    <label for="join-code">{{ t('Invitation code') }}</label>
                    <input id="join-code" v-model.trim="enter.code" class="mx-input" maxlength="80" autocomplete="off" required
                        :aria-invalid="enter.errors.code ? 'true' : undefined" :aria-describedby="enter.errors.code ? 'join-code-error' : undefined">
                    <p v-if="enter.errors.code" id="join-code-error" class="mx-error" role="alert">{{ enter.errors.code }}</p>
                </div>
                <div class="mx-actions">
                    <button class="mx-btn mx-btn-primary" :disabled="enter.processing">{{ t('Continue') }} <ArrowRight :size="18" aria-hidden="true" /></button>
                    <button v-if="renewUrl && !page.flash.renewed" type="button" class="mx-btn" @click="renewal.showModal()">{{ t('Ask for a new link') }}</button>
                </div>
            </form>
            <dialog v-if="renewUrl" ref="renewal" class="mx-dialog" aria-labelledby="renew-heading">
                <form class="mx-dialog-body" @submit.prevent="requestNew">
                    <h2 id="renew-heading">{{ t('Ask for a new link') }}</h2>
                    <div class="mx-field">
                        <label for="renew-name">{{ t('Name') }}</label>
                        <input id="renew-name" v-model.trim="renew.name" class="mx-input" maxlength="100" autocomplete="name" required>
                    </div>
                    <div class="mx-field">
                        <label for="renew-email">{{ t('Email') }}</label>
                        <input id="renew-email" v-model.trim="renew.email" class="mx-input" type="email" maxlength="190" autocomplete="email" required>
                    </div>
                    <div class="mx-field">
                        <label for="renew-message">{{ t('Message (optional)') }}</label>
                        <textarea id="renew-message" v-model.trim="renew.message" maxlength="1000" rows="2"></textarea>
                    </div>
                    <ul v-if="renew.hasErrors" class="mx-error join-errors" role="alert"><li v-for="(error, field) in renew.errors" :key="field">{{ error }}</li></ul>
                    <div class="mx-dialog-actions">
                        <button type="button" class="mx-btn" @click="renewal.close()">{{ t('Cancel') }}</button>
                        <button class="mx-btn mx-btn-primary" :disabled="renew.processing">{{ t('Send') }}</button>
                    </div>
                </form>
            </dialog>
        </template>

        <template v-else-if="invitation.confirmOwn">
            <p>{{ t('You are signed in as :name (:email).', { name: invitation.member.name, email: invitation.member.email }) }}</p>
            <div class="mx-actions">
                <button class="mx-btn mx-btn-primary" :disabled="adminChoice.processing" @click="adminChoice.post(invitation.ownUrl)">{{ t('Add it to my own account') }}</button>
                <button class="mx-btn" :disabled="adminChoice.processing" @click="adminChoice.post(invitation.signOutUrl)">{{ t('Sign out and join as someone new') }}</button>
            </div>
        </template>

        <template v-else>
            <div v-if="invitation.member" class="join-member">
                <p>{{ t('Access will be added to :name (:email).', { name: invitation.member.name, email: invitation.member.email }) }}</p>
                <button class="mx-btn mx-btn-small" :disabled="adminChoice.processing" @click="adminChoice.post(invitation.signOutUrl)">{{ t('Sign out and join as someone new') }}</button>
            </div>
            <MxJoinProgress :current="cover" :guide-count="invitation.guides.length" />
            <template v-if="cover === 0">
                <div class="join-intro">
                    <Ticket :size="30" aria-hidden="true" />
                    <div><h2 ref="stageHeading" tabindex="-1">{{ t('Server access') }}</h2><p class="mx-muted">{{ t('Review the servers included in your invitation.') }}</p></div>
                </div>
                <ul class="join-server-grid">
                    <li v-for="(server, index) in invitation.servers" :key="index"><Server :size="21" aria-hidden="true" /><div><strong>{{ server.name }}</strong><p class="mx-muted mx-small">{{ server.type }}</p></div></li>
                </ul>
                <div class="join-access-facts">
                <p v-if="invitation.days">{{ tc('{1} Access for one day.|[2,*] Access for :count days.', invitation.days) }}</p>
                <p v-if="invitation.expires">{{ t('Use the invitation by :date.', { date: invitation.expires }) }}</p>
                <p v-if="!invitation.days">{{ t('No fixed membership end date.') }}</p>
                </div>
                <p v-if="invitation.from" class="mx-muted">{{ t('Invited by :name', { name: invitation.from }) }}</p>
                <p v-if="invitation.greeting" class="join-text">{{ invitation.greeting }}</p>
                <p v-if="invitation.welcome" class="join-text">{{ invitation.welcome }}</p>
                <div class="join-next"><ShieldCheck :size="20" aria-hidden="true" /><p>{{ t('Next, set up your account. Some servers need an additional activation step after joining.') }}</p></div>
                <ul v-if="posters?.length" class="join-posters" :aria-label="t('Recently added')">
                    <li v-for="poster in posters" :key="poster.key"><img :src="`/join-posters/${poster.key}`" :alt="poster.title" loading="lazy"></li>
                </ul>
            </template>
            <template v-else-if="guide">
                <h2 ref="stageHeading" tabindex="-1">{{ guide.title }}</h2>
                <p v-if="guide.server" class="mx-muted">{{ guide.server }}</p>
                <div v-html="guide.html"></div>
                <a v-if="guide.buttonUrl && guide.buttonLabel" :href="guide.buttonUrl" class="mx-btn" target="_blank" rel="noopener noreferrer">{{ guide.buttonLabel }}</a>
            </template>
            <form v-else class="mx-form" @submit.prevent="send">
                <h2 ref="stageHeading" tabindex="-1">{{ t('Your account') }}</h2>
                <p class="mx-muted">{{ t('Your account details are used to set up access to the selected servers.') }}</p>
                <fieldset v-if="invitation.plex" class="join-group">
                    <legend>{{ t('Plex') }}</legend>
                    <p class="mx-muted mx-small">{{ t('Use your own Plex account to accept server access.') }}</p>
                    <div aria-live="polite">
                        <MxNotice v-if="plexName" tone="ok">{{ t('Signed in with Plex as :name.', { name: plexName }) }}</MxNotice>
                        <p v-else-if="plexWaiting">{{ t('Approve Clubarr in the Plex window.') }}</p>
                    </div>
                    <template v-if="!plexName">
                        <p v-if="plexError" role="alert" class="mx-error">{{ plexError }}</p>
                        <div><button class="mx-btn" type="button" @click="startPlex">{{ plexWaiting ? t('Restart Plex sign-in') : t('Sign in with Plex') }}</button></div>
                        <div class="mx-field plex-account">
                            <label for="join-plex">{{ t('Or enter your Plex email or username') }}</label>
                            <input id="join-plex" v-model.trim="form.plex_account" class="mx-input" maxlength="190" autocomplete="off" aria-describedby="join-plex-hint">
                            <p id="join-plex-hint" class="mx-hint">{{ t('When you enter your account manually, accept the invitation from Plex.') }}</p>
                        </div>
                    </template>
                </fieldset>
                <p v-if="invitation.silo" class="mx-muted">{{ t('You’ll choose your Silo username and password from the link on the next page.') }}</p>
                <template v-if="!invitation.member">
                    <div class="mx-field">
                        <label for="join-name">{{ t('Name') }}</label>
                        <input id="join-name" v-model.trim="form.name" class="mx-input" required maxlength="100" autocomplete="name">
                    </div>
                    <div class="mx-field">
                        <label for="join-email">{{ t('Email') }}</label>
                        <input id="join-email" v-model.trim="form.email" class="mx-input" type="email" required maxlength="190" autocomplete="email">
                    </div>
                </template>
                <fieldset v-if="invitation.linkable.length" class="join-group">
                    <legend>{{ t('Existing media server account') }}</legend>
                    <label class="mx-check"><input v-model="form.existing" type="checkbox"> <span>{{ t('I already have an account on :servers', { servers: invitation.linkable.join(', ') }) }}</span></label>
                </fieldset>
                <template v-if="form.existing">
                    <div class="mx-field">
                        <label for="join-existing-user">{{ t('Existing username') }}</label>
                        <input id="join-existing-user" v-model.trim="form.existing_username" class="mx-input" maxlength="100" autocomplete="username" required>
                    </div>
                    <div class="mx-field">
                        <label for="join-existing-password">{{ t('Existing password') }}</label>
                        <input id="join-existing-password" v-model="form.existing_password" class="mx-input" maxlength="200" type="password" autocomplete="current-password" required>
                    </div>
                </template>
                <div v-if="needsUsername" class="mx-field">
                    <label for="join-username">{{ t('Username for watching') }}</label>
                    <input id="join-username" v-model.trim="form.username" class="mx-input" required minlength="3" maxlength="32" autocomplete="username" pattern="[A-Za-z0-9._\-]+">
                </div>
                <template v-if="needsPassword">
                    <div class="mx-field">
                        <label for="join-password">{{ t('Password') }}</label>
                        <input id="join-password" v-model="form.password" class="mx-input" type="password" minlength="10" autocomplete="new-password" aria-describedby="join-password-hint" required>
                        <p id="join-password-hint" class="mx-hint">{{ t('Use at least 10 characters, including letters and numbers.') }}</p>
                    </div>
                    <div class="mx-field">
                        <label for="join-password-confirmation">{{ t('Confirm password') }}</label>
                        <input id="join-password-confirmation" v-model="form.password_confirmation" class="mx-input" type="password" minlength="10" autocomplete="new-password" required>
                    </div>
                </template>
                <fieldset v-if="invitation.newsletter" class="join-group">
                    <legend>{{ t('Email updates') }}</legend>
                    <label class="mx-check"><input v-model="form.newsletter" type="checkbox"> <span>{{ t('Send me the newsletter') }}</span></label>
                </fieldset>
                <ul v-if="form.hasErrors" class="mx-error join-errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="mx-actions join-navigation">
                    <button type="button" class="mx-btn" :disabled="form.processing" @click="goTo(cover - 1)"><ArrowLeft :size="18" aria-hidden="true" /> {{ t('Back') }}</button>
                    <button class="mx-btn mx-btn-primary" :disabled="form.processing" :aria-busy="form.processing">{{ form.processing ? t('Setting up your account…') : invitation.member ? t('Add to my account') : t('Create my account') }}</button>
                </div>
            </form>
            <div v-if="cover < final" class="mx-actions join-navigation">
                <button v-if="cover > 0" class="mx-btn" @click="goTo(cover - 1)"><ArrowLeft :size="18" aria-hidden="true" /> {{ t('Back') }}</button>
                <button class="mx-btn mx-btn-primary" @click="goTo(cover + 1)">{{ t('Continue') }} <ArrowRight :size="18" aria-hidden="true" /></button>
            </div>
            <p v-if="!invitation.member" class="mx-muted">{{ t('Already a member?') }} <a class="mx-link" :href="loginUrl">{{ t('Sign in') }}</a>{{ t(', then reopen this invitation.') }}</p>
        </template>
    </PublicShell>
</template>

<style scoped>
.join-member { display: grid; justify-items: start; gap: .6rem; padding: .85rem 1rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); background: var(--mx-raised); }
.join-text { white-space: pre-wrap; overflow-wrap: anywhere; }
.join-posters { display: grid; grid-template-columns: repeat(auto-fill, minmax(4rem, 1fr)); gap: .5rem; list-style: none; padding: 0; margin: 0; }
.join-posters img { display: block; width: 100%; aspect-ratio: 2 / 3; object-fit: cover; border-radius: var(--mx-radius-sm); }
.join-group { display: grid; gap: .6rem; }
.join-errors { margin: 0; padding-left: 1.1rem; }
.join-intro { display: flex; gap: .85rem; align-items: center; min-width: 0; padding: .9rem; background: var(--mx-raised); border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); }
.join-intro svg, .join-next svg, .join-server-grid svg { flex-shrink: 0; color: var(--mx-accent-text); }
.join-intro > div { min-width: 0; }
.join-server-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .55rem; list-style: none; padding: 0; margin: 0; }
.join-server-grid li { display: flex; gap: .6rem; align-items: center; padding: .75rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); min-width: 0; overflow-wrap: anywhere; }
.join-server-grid li > div { min-width: 0; }
.join-access-facts { display: grid; gap: .3rem; padding: .7rem; border-left: 3px solid var(--mx-accent); overflow-wrap: anywhere; }
.join-next { display: flex; align-items: flex-start; gap: .6rem; padding: .8rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); }
.join-navigation { flex-wrap: wrap; }
.join-navigation button { min-height: 2.75rem; white-space: normal; }
.mx-form input { min-width: 0; max-width: 100%; }
@media (max-width: 520px) {
    .join-navigation { display: grid; grid-template-columns: minmax(0, 1fr); }
    .join-navigation .mx-btn { width: 100%; }
    .join-posters { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
</style>
