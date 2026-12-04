<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, UserPlus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import InvitationShare from '../components/InvitationShare.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, remaining: Number, validDays: Number, mailEnabled: Boolean, storeUrl: String, invitations: Array });
const page = usePage();
const invitation = computed(() => page.flash.memberInvitation);
const editor = ref(null);
const form = useForm({ email: '', greeting: '' });

function submit() {
    form.post(props.storeUrl, { onSuccess: () => { form.reset(); editor.value.close(); } });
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
            <InvitationShare :link="invitation.url" />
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
                    <div>
                        <strong>{{ item.label || 'Friend invitation' }}</strong>
                        <span v-if="item.servers.length">{{ item.servers.join(' · ') }}</span>
                        <span v-if="item.date">Created {{ item.date }}<template v-if="item.expiry"> · Expires {{ item.expiry }}</template></span>
                    </div>
                    <span class="pill" :class="{ good: item.joined }">{{ item.status }}</span>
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
