<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ invitation: Object, posters: Array, problem: String, waitlistUrl: String, renewUrl: String, codeUrl: String, loginUrl: String });
const page = usePage();
const cover = ref(0);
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

function send() {
    form.post(props.invitation.storeUrl, { onError: () => form.reset('password', 'password_confirmation', 'existing_password') });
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
            plexError.value = 'Plex sign-in could not be completed. Start again or enter your Plex account below.';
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
        plexError.value = 'Plex sign-in could not start. Try again or enter your Plex account below.';
    }
}

watch(() => props.invitation?.plex?.name, name => { if (name) plexName.value = name; });
onMounted(() => { if (plexWaiting.value) poll = setTimeout(checkPlex, 1000); });
onUnmounted(stopPlex);
</script>

<template>
    <PublicShell :title="invitation ? 'You’re invited!' : 'Join with an invitation'" wide>
        <template v-if="!invitation">
            <p v-if="problem" role="status">{{ problem }}</p>
            <p v-if="page.flash.renewed" role="status">Thanks. We will email you if a new link is approved.</p>
            <p v-if="waitlistUrl"><a class="text-link" :href="waitlistUrl">Join the waiting list</a></p>
            <form class="public-form" @submit.prevent="enter.post(codeUrl)">
                <label>Invitation code<input v-model.trim="enter.code" maxlength="80" autocomplete="off" required></label>
                <p v-if="enter.errors.code" class="errors" role="alert">{{ enter.errors.code }}</p>
                <div class="row-actions">
                    <button class="button primary" :disabled="enter.processing">Continue <ArrowRight :size="18" /></button>
                    <button v-if="renewUrl && !page.flash.renewed" type="button" class="button secondary" @click="renewal.showModal()">Ask for a new link</button>
                </div>
            </form>
            <dialog v-if="renewUrl" ref="renewal" class="surface editor" aria-labelledby="renew-heading">
                <form @submit.prevent="requestNew">
                    <h2 id="renew-heading">Ask for a new link</h2>
                    <label>Name<input v-model.trim="renew.name" maxlength="100" required></label>
                    <label>Email<input v-model.trim="renew.email" type="email" maxlength="190" required></label>
                    <label>Message (optional)<textarea v-model.trim="renew.message" maxlength="1000" rows="2"></textarea></label>
                    <ul v-if="renew.hasErrors" class="errors" role="alert"><li v-for="(error, field) in renew.errors" :key="field">{{ error }}</li></ul>
                    <div class="dialog-actions">
                        <button type="button" class="button secondary" @click="renewal.close()">Cancel</button>
                        <button class="button primary" :disabled="renew.processing">Send</button>
                    </div>
                </form>
            </dialog>
        </template>

        <template v-else-if="invitation.confirmOwn">
            <p>You are signed in as <strong>{{ invitation.member.name }}</strong> ({{ invitation.member.email }}).</p>
            <div class="row-actions join-actions">
                <button class="button primary" :disabled="adminChoice.processing" @click="adminChoice.post(invitation.ownUrl)">Add it to my own account</button>
                <button class="button secondary" :disabled="adminChoice.processing" @click="adminChoice.post(invitation.signOutUrl)">Sign out and join as someone new</button>
            </div>
        </template>

        <template v-else>
            <div v-if="invitation.member" class="join-member">
                <p>Access will be added to {{ invitation.member.name }} ({{ invitation.member.email }}).</p>
                <button class="button secondary" :disabled="adminChoice.processing" @click="adminChoice.post(invitation.signOutUrl)">Sign out and join as someone new</button>
            </div>
            <template v-if="cover === 0">
                <h2>Server access</h2>
                <ul class="lines">
                    <li v-for="(server, index) in invitation.servers" :key="index"><strong>{{ server.name }}</strong><span class="pill">{{ server.type }}</span></li>
                </ul>
                <p v-if="invitation.days">Access for {{ invitation.days }} days.</p>
                <p v-if="invitation.expires">Use the invitation by {{ invitation.expires }}.</p>
                <p v-if="invitation.from" class="muted">Invited by {{ invitation.from }}</p>
                <p v-if="invitation.greeting" class="join-text">{{ invitation.greeting }}</p>
                <p v-if="invitation.welcome" class="join-text">{{ invitation.welcome }}</p>
                <ul v-if="posters?.length" class="join-posters" aria-label="Recently added">
                    <li v-for="poster in posters" :key="poster.key"><img :src="`/join-posters/${poster.key}`" :alt="poster.title" loading="lazy"></li>
                </ul>
            </template>
            <template v-else-if="guide">
                <h2>{{ guide.title }}</h2>
                <p v-if="guide.server" class="muted">{{ guide.server }}</p>
                <div v-html="guide.html"></div>
                <a v-if="guide.buttonUrl && guide.buttonLabel" :href="guide.buttonUrl" class="button secondary" target="_blank" rel="noopener noreferrer">{{ guide.buttonLabel }}</a>
            </template>
            <form v-else class="public-form" @submit.prevent="send">
                <h2>Your account</h2>
                <fieldset v-if="invitation.plex">
                    <legend>Plex</legend>
                    <p v-if="plexName" role="status">Signed in with Plex as {{ plexName }}.</p>
                    <template v-else>
                        <p v-if="plexWaiting" role="status">Approve Clubarr in the Plex window.</p>
                        <p v-if="plexError" role="alert" class="errors">{{ plexError }}</p>
                        <button class="button secondary" type="button" @click="startPlex">{{ plexWaiting ? 'Restart Plex sign-in' : 'Sign in with Plex' }}</button>
                        <label class="plex-account">Or enter your Plex email or username
                            <input v-model.trim="form.plex_account" maxlength="190" autocomplete="off">
                        </label>
                        <p class="muted">When you enter your account manually, accept the invitation from Plex.</p>
                    </template>
                </fieldset>
                <p v-if="invitation.silo" class="muted">You’ll choose your Silo username and password from the link on the next page.</p>
                <template v-if="!invitation.member">
                    <label>Name<input v-model.trim="form.name" required maxlength="100" autocomplete="name"></label>
                    <label>Email<input v-model.trim="form.email" type="email" required maxlength="190" autocomplete="email"></label>
                </template>
                <fieldset v-if="invitation.linkable.length">
                    <legend>Existing media server account</legend>
                    <label><input v-model="form.existing" type="checkbox"> I already have an account on {{ invitation.linkable.join(', ') }}</label>
                </fieldset>
                <template v-if="form.existing">
                    <label>Existing username<input v-model.trim="form.existing_username" maxlength="100" required></label>
                    <label>Existing password<input v-model="form.existing_password" maxlength="200" type="password" required></label>
                </template>
                <label v-if="needsUsername">Username for watching<input v-model.trim="form.username" required minlength="3" maxlength="32" pattern="[A-Za-z0-9._\-]+"></label>
                <template v-if="needsPassword">
                    <label>Password<input v-model="form.password" type="password" minlength="10" autocomplete="new-password" required></label>
                    <label>Confirm password<input v-model="form.password_confirmation" type="password" minlength="10" autocomplete="new-password" required></label>
                </template>
                <fieldset v-if="invitation.newsletter">
                    <legend>Email updates</legend>
                    <label><input v-model="form.newsletter" type="checkbox"> Send me the newsletter</label>
                </fieldset>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="row-actions">
                    <button type="button" class="button secondary" @click="cover--"><ArrowLeft :size="18" /> Back</button>
                    <button class="button primary" :disabled="form.processing">{{ invitation.member ? 'Add to my account' : 'Create my account' }}</button>
                </div>
            </form>
            <div v-if="cover < final" class="row-actions join-actions">
                <button v-if="cover > 0" class="button secondary" @click="cover--"><ArrowLeft :size="18" /> Back</button>
                <button class="button primary" @click="cover++">Continue <ArrowRight :size="18" /></button>
            </div>
            <p v-if="!invitation.member" class="muted join-actions">Already a member? <a class="text-link" :href="loginUrl">Sign in</a>, then reopen this invitation.</p>
        </template>
    </PublicShell>
</template>

<style scoped>
.join-actions, .join-member { margin-top: 1rem; }
.join-member { padding-block: .8rem; }
.join-text { white-space: pre-wrap; overflow-wrap: anywhere; }
.join-posters { display: grid; grid-template-columns: repeat(auto-fill, minmax(4rem, 1fr)); gap: .5rem; list-style: none; padding: 0; }
.join-posters img { display: block; width: 100%; aspect-ratio: 2 / 3; object-fit: cover; border-radius: .4rem; }
.public-form fieldset label.plex-account { display: grid; margin-block: .6rem; }
</style>
