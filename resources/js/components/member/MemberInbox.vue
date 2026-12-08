<script setup>
import { useForm } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';
import { dateTime } from '../../support/format.js';
const props = defineProps({ notifications: { type:Object, required:true } });
const form = useForm({ id:null, all:false });
function markRead(id = null) {
    form.id = id;
    form.all = id === null;
    form.post(props.notifications.read, { preserveScroll:true });
}
</script>

<template>
    <section v-if="notifications.read" class="mx-card ni" aria-labelledby="ni-title">
        <div class="ni-head">
            <div><h2 id="ni-title">{{ t('Notification inbox') }}</h2><p class="mx-muted mx-small">{{ t(':count unread', { count: notifications.unread }) }} · {{ t('Latest 30 notes in 30 days') }}</p></div>
            <button v-if="notifications.unread" type="button" class="mx-btn" :disabled="form.processing" @click="markRead()">{{ t('Mark all as read') }}</button>
        </div>
        <p class="mx-muted mx-small">{{ t('Account notes and membership reminders appear here. External delivery and security email are separate.') }}</p>
        <p v-if="!notifications.inbox?.length" class="mx-muted">{{ t('No notifications yet') }}</p>
        <article v-for="note in notifications.inbox" :key="note.id" class="ni-note">
            <div class="ni-head"><strong>{{ note.title }}</strong><span v-if="!note.read" class="ni-unread">{{ t('Unread') }}</span></div>
            <p>{{ note.body }}</p><small class="mx-muted">{{ dateTime(note.at) }}</small>
            <button v-if="!note.read" type="button" class="mx-btn" :disabled="form.processing" @click="markRead(note.id)">{{ t('Mark as read') }}<span class="mx-sr"> {{ note.title }}</span></button>
        </article>
        <p v-if="form.hasErrors" class="mx-error" role="alert">{{ Object.values(form.errors).join(' · ') }}</p>
    </section>
</template>

<style scoped>
.ni { display:grid; gap:.75rem; min-width:0; }
.ni-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.5rem; }
.ni h2, .ni p { margin:0; }
.ni-note { display:grid; gap:.45rem; border-top:1px solid var(--mx-line); padding-top:.75rem; overflow-wrap:anywhere; }
.ni-note p { white-space:pre-wrap; }
.ni .mx-btn { min-height:44px; justify-self:start; }
.ni-unread { font-size:.8rem; font-weight:600; }
</style>
