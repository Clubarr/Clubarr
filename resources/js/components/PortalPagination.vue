<script setup>
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '../../theme/icons.js';

defineProps({ records: Object, label: String, previous: { type: String, default: 'Previous page' }, next: { type: String, default: 'Next page' } });
</script>

<template>
    <nav v-if="records.last_page > 1" class="pagination" :aria-label="label">
        <Link v-if="records.prev_page_url" class="icon-button" :href="records.prev_page_url" :aria-label="previous" :title="previous"><ChevronLeft data-icon-role="heading" /></Link>
        <span>Page {{ records.current_page }} of {{ records.last_page }}</span>
        <Link v-if="records.next_page_url" class="icon-button" :href="records.next_page_url" :aria-label="next" :title="next"><ChevronRight data-icon-role="heading" /></Link>
    </nav>
</template>
