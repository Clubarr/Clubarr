<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Send, UserPlus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxInvitationShare from '../components/member/MxInvitationShare.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxStatus from '../components/member/MxStatus.vue';
import { t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, remaining: Number, validDays: Number, mailEnabled: Boolean, storeUrl: String, invitations: Array });
const page = usePage();
const invitation = computed(() => page.flash.memberInvitation);
const writing = ref(false);
const form = useForm({ email: '', greeting: '' });

function submit() {
    form.post(props.storeUrl, { onSuccess: () => { form.reset(); writing.value = false; } });
}
</script>

<template>
    <AppShell :title="t('Invite a friend')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <Link class="mx-link mx-small inv-back" :href="urls.access"><ArrowLeft :size="16" aria-hidden="true" />{{ t('My access') }}</Link>
                <h1>{{ t('Invite a friend') }}</h1>
                <p>{{ tc('{1} Each link is for one person and is valid for :count day.|[2,*] Each link is for one person and is valid for :count days.', validDays) }}</p>
            </div>
            <div class="mx-head-actions"><button type="button" class="mx-btn mx-btn-primary" :disabled="remaining === 0" @click="writing = true"><UserPlus :size="18" aria-hidden="true" />{{ t('Make an invitation') }}</button></div>
        </header>

        <MxNotice v-if="invitation" tone="ok" :title="t('Invitation link')" role="status">
            <p v-if="invitation.pending">{{ t('The link works after an admin approves it.') }}</p>
            <p class="mx-muted">{{ t('Copy the link now. It is shown once.') }}</p>
            <MxInvitationShare :link="invitation.url" />
            <ul v-if="invitation.results.length" class="inv-results">
                <li v-for="(result, index) in invitation.results" :key="index">{{ result.text }}</li>
            </ul>
        </MxNotice>

        <div class="mx-split">
            <MxSection :title="t('Your invitations')">
                <ul v-if="invitations.length" class="mx-card mx-list inv-list">
                    <li v-for="item in invitations" :key="item.id">
                        <div class="mx-list-main">
                            <strong class="mx-truncate">{{ item.label || t('Friend invitation') }}</strong>
                            <span v-if="item.servers.length" class="mx-muted mx-small">{{ item.servers.join(' · ') }}</span>
                            <span v-if="item.date" class="mx-muted mx-small">{{ t('Created :date', { date: item.date }) }}<template v-if="item.expiry"> · {{ t('Expires :date', { date: item.expiry }) }}</template></span>
                        </div>
                        <MxStatus :status="item.joined ? 'active' : 'waiting'" :label="item.status" />
                    </li>
                </ul>
                <MxEmpty v-else :icon="Send" :title="t('You have no invitations yet.')" :body="t('Invite someone you would like to watch with. Each invitation is a link you send to one person.')">
                    <button type="button" class="mx-btn mx-btn-primary" :disabled="remaining === 0" @click="writing = true">{{ t('Make an invitation') }}</button>
                </MxEmpty>
            </MxSection>
            <aside class="mx-card mx-card-flat inv-side" :aria-label="t('Invitations left')">
                <strong class="inv-count">{{ remaining }}</strong>
                <h2>{{ remaining ? t('remaining this month') : t('No invitations left this month') }}</h2>
                <p class="mx-muted mx-small">{{ t('The count starts again each month.') }}</p>
            </aside>
        </div>

        <MxDialog :open="writing" :title="t('Make an invitation')" @close="writing = false">
            <form id="invite-form" class="mx-form inv-form" @submit.prevent="submit">
                <label v-if="mailEnabled" class="mx-field"><span>{{ t('Friend’s email (optional)') }}</span>
                    <input v-model.trim="form.email" class="mx-input" type="email" maxlength="190" autocomplete="off">
                </label>
                <label class="mx-field"><span>{{ t('Personal message (optional)') }}</span><textarea v-model.trim="form.greeting" rows="3" maxlength="1000"></textarea></label>
                <ul v-if="form.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="writing = false">{{ t('Cancel') }}</button>
                <button class="mx-btn mx-btn-primary" type="submit" form="invite-form" :disabled="form.processing">{{ t('Create invitation') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped>
.inv-back { display: inline-flex; align-items: center; gap: .3rem; width: fit-content; min-height: 2.75rem; }
.inv-results { margin: .5rem 0 0; padding-left: 1.2rem; }
.mx-card.inv-list { margin: 0; padding-block: .4rem; }
.inv-side { display: grid; gap: .35rem; align-content: start; }
.inv-side h2 { font-size: 1rem; }
.inv-side p { margin: 0; }
.inv-count { font-family: var(--mx-display); font-size: 3rem; line-height: 1; letter-spacing: -.03em; color: var(--mx-accent-text); font-variant-numeric: tabular-nums; }
.inv-form { max-width: none; }
@media (min-width: 1021px) { .inv-side { position: sticky; top: calc(var(--mx-bar) + 1rem); } }
</style>
