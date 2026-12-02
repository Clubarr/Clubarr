<script setup>
import { Clapperboard } from 'lucide-vue-next';

defineProps({ data: Object, urls: Object });
defineEmits(['attendance']);
</script>

<template>
    <section v-if="data.events.length || data.challenges.length" class="member-grid">
        <article v-for="event in data.events" :key="event.id" class="surface member-card">
            <h3>Movie night: {{ event.title }}</h3>
            <p class="muted">{{ event.date }}<template v-if="event.server"> · {{ event.server }}</template></p>
            <p v-if="event.note">{{ event.note }}</p>
            <p class="muted">{{ event.count }} attending</p>
            <button type="button" class="button secondary" :aria-pressed="event.coming" @click="$emit('attendance', event)">{{ event.coming ? 'Cancel RSVP' : 'I’m coming' }}</button>
        </article>
        <article v-for="challenge in data.challenges" :key="`challenge-${challenge.id}`" class="surface member-card">
            <h3>{{ challenge.title }}</h3>
            <p class="muted">Until {{ challenge.date }}</p>
            <p v-if="challenge.note">{{ challenge.note }}</p>
            <progress :value="challenge.progress" :max="challenge.target" :aria-label="challenge.title"></progress>
            <p class="muted">{{ challenge.progress }} of {{ challenge.target }} {{ challenge.unit }}</p>
        </article>
    </section>
    <section v-for="row in data.rows" :key="row.title">
        <div class="section-heading"><h2>{{ row.title }}</h2></div>
        <ul class="access-poster-row">
            <li v-for="(item, index) in row.items" :key="index">
                <div class="catalog-poster">
                    <Clapperboard :size="22" aria-hidden="true" />
                    <img v-if="item.poster" :src="item.poster" alt="" loading="lazy" @error="$event.target.hidden = true">
                </div>
                <strong>{{ item.title }}</strong>
                <p v-if="item.detail" class="muted">{{ item.detail }}</p>
                <progress v-if="item.progress != null" :value="item.progress" max="100" :aria-label="`Progress for ${item.title}`"></progress>
            </li>
        </ul>
    </section>
    <section v-if="data.activity.length" class="surface section">
        <div class="section-heading"><h2>In the club</h2><a class="text-link" :href="urls.club">Open the club</a></div>
        <ul class="lines">
            <li v-for="(item, index) in data.activity" :key="index">
                <a v-if="item.url" :href="item.url" class="text-link">{{ item.text }}</a>
                <span v-else>{{ item.text }}</span>
                <small v-if="item.when" class="muted">{{ item.when }}</small>
            </li>
        </ul>
    </section>
    <section v-if="data.requests.length" class="surface section">
        <div class="section-heading"><h2>Your latest requests</h2><a v-if="urls.requests" class="text-link" :href="urls.requests">All requests</a></div>
        <ul class="lines"><li v-for="request in data.requests" :key="request.id">{{ request.title }}</li></ul>
    </section>
    <section v-if="data.stats" class="surface section">
        <div class="section-heading"><h2>Viewing statistics</h2><a class="text-link" :href="urls.stats">More statistics</a></div>
        <dl class="access-details">
            <dt>Watched, 7 days</dt><dd>{{ data.stats.hours7 }} h</dd>
            <dt>Watched, 30 days</dt><dd>{{ data.stats.hours30 }} h</dd>
            <dt>Plays, 30 days</dt><dd>{{ data.stats.plays30 }}</dd>
        </dl>
    </section>
</template>
