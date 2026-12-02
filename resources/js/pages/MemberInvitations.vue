<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Copy, UserPlus } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, remaining: Number, validDays: Number, mailEnabled: Boolean, storeUrl: String, invitations: Array });
const page = usePage();
const invitation = computed(() => page.flash.memberInvitation);
const editor = ref(null);
const linkInput = ref(null);
const copied = ref(false);
const qr = ref('');
const hasShare = typeof navigator.share === 'function';
const form = useForm({ email: '', greeting: '' });

watch(invitation, () => { copied.value = false; qr.value = ''; });

function submit() {
    form.post(props.storeUrl, { onSuccess: () => { form.reset(); editor.value.close(); } });
}

async function copy() {
    try {
        await navigator.clipboard.writeText(invitation.value.url);
        copied.value = true;
    } catch {
        await nextTick();
        linkInput.value?.select();
    }
}

function showQr() {
    qr.value = window.clubarrQr(invitation.value.url);
}

function share() {
    window.clubarrShare(props.site.name, 'Open the link to join.', invitation.value.url);
}
</script>

<template>
    <AppShell title="Invite a friend" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div>
                <Link class="text-link" :href="urls.access"><ArrowLeft :size="16" /> My access</Link>
                <h1>Invite a friend</h1>
            </div>
            <button type="button" class="button primary" :disabled="remaining === 0" @click="editor.showModal()"><UserPlus :size="18" /> Make an invitation</button>
        </header>
        <section v-if="invitation" class="surface section" aria-live="polite">
            <h2>Invitation link</h2>
            <p v-if="invitation.pending">The link works after an admin approves it.</p>
            <p class="muted">Copy the link now. It is shown once.</p>
            <label for="friend-link" class="sr-only">Invitation URL</label>
            <div class="inline">
                <input id="friend-link" ref="linkInput" :value="invitation.url" readonly>
                <button type="button" class="button secondary" @click="copy"><Copy :size="16" /> {{ copied ? 'Copied' : 'Copy link' }}</button>
                <button v-if="hasShare" type="button" class="button secondary" @click="share">Share</button>
                <button v-if="!qr" type="button" class="button secondary" @click="showQr">Show QR code</button>
            </div>
            <div v-if="qr" class="invite-qr" role="img" aria-label="Invitation QR code" v-html="qr"></div>
            <ul v-if="invitation.results.length">
                <li v-for="(result, index) in invitation.results" :key="index">{{ result.text }}</li>
            </ul>
        </section>
        <section class="surface section">
            <h2>{{ remaining ? `${remaining} remaining this month` : 'No invitations left this month' }}</h2>
            <p class="muted">Each link is for one person and is valid for {{ validDays }} days.</p>
        </section>
        <section class="surface section">
            <h2>Your invitations</h2>
            <ul v-if="invitations.length" class="lines">
                <li v-for="item in invitations" :key="item.id">
                    <div><strong>{{ item.label }}</strong><span>{{ item.date }}</span></div>
                    <span class="pill">{{ item.status }}</span>
                </li>
            </ul>
            <p v-else class="muted">You have no invitations yet.</p>
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="create-friend-invite">
            <form @submit.prevent="submit">
                <h2 id="create-friend-invite">Make an invitation</h2>
                <label v-if="mailEnabled">Friend’s email (optional)
                    <input v-model.trim="form.email" type="email" maxlength="190">
                </label>
                <label>Personal message (optional)<textarea v-model.trim="form.greeting" rows="3" maxlength="1000"></textarea></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="editor.close()">Cancel</button>
                    <button class="button primary" :disabled="form.processing">Create invitation</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.invite-qr { width: min(100%, 12rem); margin-block: 1rem; padding: .5rem; border-radius: .5rem; background: white; }
.invite-qr :deep(svg) { display: block; width: 100%; }
</style>
