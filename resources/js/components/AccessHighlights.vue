<script setup>
import { t } from '../support/i18n.js';
import MxSection from './member/MxSection.vue';
import TitleRail from './member/TitleRail.vue';

// The member's own corner of the access page: movie nights, challenges, rows of titles, club activity, requests and viewing statistics.
defineProps({ data: Object, urls: Object });
defineEmits(['attendance']);
</script>

<template>
    <div v-if="data.events.length || data.challenges.length" class="mx-grid">
        <article v-for="event in data.events" :key="event.id" class="mx-card hl-card">
            <h3>{{ t('Movie night: :title', { title: event.title }) }}</h3>
            <p class="mx-muted mx-small">{{ event.date }}<template v-if="event.server"> · {{ event.server }}</template></p>
            <p v-if="event.note">{{ event.note }}</p>
            <p class="mx-muted mx-small">{{ t(':count attending', { count: event.count }) }}</p>
            <button type="button" class="mx-btn" :aria-pressed="event.coming" @click="$emit('attendance', event)">{{ event.coming ? t('Cancel RSVP') : t('I’m coming') }}</button>
        </article>
        <article v-for="challenge in data.challenges" :key="`challenge-${challenge.id}`" class="mx-card hl-card">
            <h3>{{ challenge.title }}</h3>
            <p class="mx-muted mx-small">{{ t('Until :date', { date: challenge.date }) }}</p>
            <p v-if="challenge.note">{{ challenge.note }}</p>
            <progress class="hl-progress" :value="challenge.progress" :max="challenge.target" :aria-label="challenge.title"></progress>
            <p class="mx-muted mx-small">{{ t(':progress of :target :unit', { progress: challenge.progress, target: challenge.target, unit: challenge.unit }) }}</p>
        </article>
    </div>

    <MxSection v-for="row in data.rows" :key="row.title" :title="row.title">
        <TitleRail :label="row.title" :items="row.items.map(item => ({ title: item.title, poster: item.poster, detail: item.detail, percent: item.progress }))" />
    </MxSection>

    <div v-if="data.activity.length || data.requests.length" class="mx-split hl-split">
        <MxSection v-if="data.activity.length" :title="t('In the club')">
            <template #actions><a class="mx-btn mx-btn-quiet mx-btn-small" :href="urls.club">{{ t('Open the club') }}</a></template>
            <ul class="mx-list mx-card">
                <li v-for="(item, index) in data.activity" :key="index" class="hl-line">
                    <a v-if="item.url" :href="item.url" class="mx-link">{{ item.text }}</a>
                    <span v-else>{{ item.text }}</span>
                    <small v-if="item.when" class="mx-muted">{{ item.when }}</small>
                </li>
            </ul>
        </MxSection>
        <MxSection v-if="data.requests.length" :title="t('Your latest requests')">
            <template v-if="urls.requests" #actions><a class="mx-btn mx-btn-quiet mx-btn-small" :href="urls.requests">{{ t('All requests') }}</a></template>
            <ul class="mx-list mx-card">
                <li v-for="request in data.requests" :key="request.id">{{ request.title }}</li>
            </ul>
        </MxSection>
    </div>

    <MxSection v-if="data.stats" :title="t('Viewing statistics')">
        <template #actions><a class="mx-btn mx-btn-quiet mx-btn-small" :href="urls.stats">{{ t('More statistics') }}</a></template>
        <dl class="mx-facts mx-card">
            <div><dt>{{ t('Watched, 7 days') }}</dt><dd>{{ t(':hours h', { hours: data.stats.hours7 }) }}</dd></div>
            <div><dt>{{ t('Watched, 30 days') }}</dt><dd>{{ t(':hours h', { hours: data.stats.hours30 }) }}</dd></div>
            <div><dt>{{ t('Plays, 30 days') }}</dt><dd>{{ data.stats.plays30 }}</dd></div>
        </dl>
    </MxSection>
</template>

<style scoped>
.hl-card { display: grid; gap: .5rem; align-content: start; }
.hl-card h3, .hl-card p { margin: 0; }
.hl-card .mx-btn { justify-self: start; }
.hl-progress { width: 100%; height: .5rem; accent-color: var(--mx-accent); }
.hl-line { flex-wrap: wrap; justify-content: space-between; }
.hl-split { grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); }
.hl-split .mx-list { padding-block: .25rem; }
</style>
