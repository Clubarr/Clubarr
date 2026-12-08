<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { mark, t } from '../../support/i18n.js';
import MxEmpty from './MxEmpty.vue';

// Which kinds of message come where. A table: each row a kind, each column a channel the
// site and the member have; every switch is labelled "<kind>, <channel>".
const props = defineProps({ notifications: { type: Object, required: true } });

const KINDS = {
    membership: [mark('Membership'), mark('Warnings before your access ends, and when it ends, is extended or paused.')],
    access: [mark('Access to servers'), mark('Access given, changed or removed, and setup reminders.')],
    requests: [mark('Requests and wishes'), mark('Answers to what you asked for.')],
    request_status: [mark('Ready to watch'), mark('Something you asked for is ready, and new episodes of your shows.')],
    system: [mark('Messages from the club'), mark('Messages from the club and answers from support.')],
    operations: [mark('Maintenance and events'), mark('Planned maintenance and events such as movie nights.')],
};
const CHANNELS = { mail: mark('Email'), discord: mark('Discord'), push: mark('Push'), in_app: mark('In-app') };

const channels = computed(() => [...props.notifications.channels, ...(props.notifications.matrix?.membership?.in_app !== undefined ? ['in_app'] : [])]);
const form = useForm({ preferences: JSON.parse(JSON.stringify(props.notifications.matrix ?? {})) });

function save() {
    form.post(props.notifications.save, { preserveScroll: true });
}
</script>

<template>
    <MxEmpty v-if="!channels.length" :title="t('No notification channels yet')" :body="t('The club has not set up email, Discord or push messages. You still see everything here on your pages.')" />
    <form v-else class="nm" @submit.prevent="save">
        <div class="nm-scroll">
            <table class="nm-table">
                <caption class="mx-sr">{{ t('Which messages you get, and where') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('Kind of message') }}</th>
                        <th v-for="channel in channels" :key="channel" scope="col">{{ t(CHANNELS[channel]) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(text, kind) in KINDS" :key="kind">
                        <th scope="row">
                            <strong>{{ t(text[0]) }}</strong>
                            <span class="mx-muted mx-small">{{ t(text[1]) }}</span>
                        </th>
                        <td v-for="channel in channels" :key="channel">
                            <label class="mx-toggle">
                                <input v-model="form.preferences[kind][channel]" type="checkbox" role="switch">
                                <span class="mx-toggle-track" aria-hidden="true" />
                                <span class="mx-sr">{{ t(':kind by :channel', { kind: t(text[0]), channel: t(CHANNELS[channel]) }) }}</span>
                            </label>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="mx-muted mx-small">{{ t('In-app notes are kept for 30 days. Turning them off does not affect email, Discord or push preferences.') }}</p>
        <p class="mx-muted mx-small">{{ t('Security messages, such as a sign-in from a new device or a changed email address, always come by email.') }}</p>
        <ul v-if="form.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
        <div class="nm-actions">
            <button class="mx-btn mx-btn-primary" :disabled="form.processing || !form.isDirty">{{ t('Save notification settings') }}</button>
            <span v-if="form.recentlySuccessful" class="mx-small" role="status">{{ t('Saved') }}</span>
        </div>
    </form>
</template>

<style scoped>
.nm { display: grid; gap: 1rem; }
.nm-scroll { overflow-x: auto; }
.nm-table { width: 100%; border-collapse: collapse; min-width: 28rem; }
.nm-table th, .nm-table td { padding: .8rem .6rem; border-top: 1px solid var(--mx-line); text-align: left; vertical-align: middle; }
.nm-table thead th { border-top: 0; color: var(--mx-muted); font-size: .8125rem; font-weight: 600; }
.nm-table td, .nm-table thead th:not(:first-child) { width: 6rem; text-align: center; }
.nm-table tbody th { font-weight: 400; }
.nm-table tbody th > * { display: block; }
.nm-actions { display: flex; align-items: center; gap: 1rem; }
</style>
