<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, inject } from 'vue';
import NavBadge from './NavBadge.vue';

defineProps({ urls: Object, current: String });
const page = usePage();
const allowed = (key, url) => page.props.adminNavigation ? Boolean(page.props.adminNavigation.links?.[key]) : Boolean(url);
const badges = inject('navigationBadges', computed(() => page.props.navigationBadges ?? {}));
</script>

<template>
    <nav class="row-actions" aria-label="Support sections">
        <Link v-if="allowed('admin-tickets', urls.adminTickets)" :href="badges.ticketsLink ?? urls.adminTickets" class="button" :class="current === 'admin-tickets' ? 'primary' : 'secondary'" :aria-current="current === 'admin-tickets' ? 'page' : undefined">Tickets <NavBadge :count="badges.tickets" /></Link>
        <Link v-if="allowed('admin-extensions', urls.adminExtensions)" :href="urls.adminExtensions" class="button" :class="current === 'admin-extensions' ? 'primary' : 'secondary'" :aria-current="current === 'admin-extensions' ? 'page' : undefined">Access extensions <NavBadge :count="badges.extensions" /></Link>
        <Link v-if="allowed('admin-wishes', urls.adminWishes)" :href="urls.adminWishes" class="button" :class="current === 'admin-wishes' ? 'primary' : 'secondary'" :aria-current="current === 'admin-wishes' ? 'page' : undefined">Wishes <NavBadge :count="badges.wishes" /></Link>
        <Link v-if="allowed('club-moderation', urls.adminReports) && urls.adminReports" :href="urls.adminReports" class="button" :class="current === 'club-moderation' ? 'primary' : 'secondary'"
            :aria-current="current === 'club-moderation' ? 'page' : undefined">Reported posts <NavBadge :count="badges.reports" /></Link>
    </nav>
</template>
