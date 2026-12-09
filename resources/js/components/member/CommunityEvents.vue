<script setup>
import { useForm } from '@inertiajs/vue3';
import MxEmpty from './MxEmpty.vue';
import MxSection from './MxSection.vue';
import { t } from '../../support/i18n.js';

defineProps({ data: Object });
const form = useForm({ coming: false, community: true });
function attendance(event) {
    if (form.processing) return;
    form.coming = !event.coming;
    form.post(event.url, { preserveScroll: true });
}
</script>

<template>
    <MxSection :title="t('Movie nights and challenges')">
        <div v-if="data.events.length || data.challenges.length" class="mx-grid" style="--mx-col: 20rem">
            <article v-for="event in data.events" :key="'event-' + event.id" class="mx-card event-card">
                <h3>{{ t('Movie night: :title', { title: event.title }) }}</h3>
                <p class="mx-muted mx-small">{{ event.date }}<template v-if="event.server"> · {{ event.server }}</template></p>
                <p v-if="event.note">{{ event.note }}</p>
                <p class="mx-muted mx-small">{{ t(':count attending', { count: event.count }) }}</p>
                <button type="button" class="mx-btn" :disabled="form.processing" :aria-pressed="event.coming" @click="attendance(event)">{{ event.coming ? t('Cancel RSVP') : t('I’m coming') }}</button>
            </article>
            <article v-for="challenge in data.challenges" :key="'challenge-' + challenge.id" class="mx-card event-card">
                <h3>{{ challenge.title }}</h3>
                <p class="mx-muted mx-small">{{ t('Until :date', { date: challenge.date }) }}</p>
                <p v-if="challenge.note">{{ challenge.note }}</p>
                <progress :value="challenge.progress" :max="challenge.target" :aria-label="challenge.title"></progress>
                <p class="mx-muted mx-small">{{ t(':progress of :target :unit', { progress: challenge.progress, target: challenge.target, unit: challenge.unit }) }}</p>
            </article>
        </div>
        <MxEmpty v-else :title="t('No upcoming movie nights or challenges.')" />
        <p v-for="(message, field) in form.errors" :key="field" class="mx-error" role="alert">{{ message }}</p>
    </MxSection>
</template>

<style scoped>
.event-card { display: grid; gap: .65rem; align-content: start; overflow-wrap: anywhere; }
.event-card h3, .event-card p { margin: 0; }
.event-card .mx-btn { justify-self: start; }
.event-card progress { width: 100%; accent-color: var(--mx-accent); }
</style>
