<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ urls: Object, current: String });
</script>

<template>
    <nav class="row-actions" aria-label="Support sections">
        <Link :href="urls.adminTickets" class="button" :class="current === 'admin-tickets' ? 'primary' : 'secondary'" :aria-current="current === 'admin-tickets' ? 'page' : undefined">Tickets</Link>
        <Link :href="urls.adminExtensions" class="button" :class="current === 'admin-extensions' ? 'primary' : 'secondary'" :aria-current="current === 'admin-extensions' ? 'page' : undefined">Access extensions</Link>
        <Link :href="urls.adminWishes" class="button" :class="current === 'admin-wishes' ? 'primary' : 'secondary'" :aria-current="current === 'admin-wishes' ? 'page' : undefined">Wishes</Link>
    </nav>
</template>
