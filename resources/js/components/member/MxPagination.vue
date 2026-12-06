<script setup>
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { t } from '../../support/i18n.js';

// Previous and next links for a Laravel paginator.
defineProps({ records: Object, label: String });
</script>

<template>
    <nav v-if="records.last_page > 1" class="mx-pager" :aria-label="label">
        <Link v-if="records.prev_page_url" class="mx-btn mx-btn-small" :href="records.prev_page_url"><ChevronLeft :size="18" aria-hidden="true" />{{ t('Previous page') }}</Link>
        <span class="mx-muted mx-small">{{ t('Page :page of :last', { page: records.current_page, last: records.last_page }) }}</span>
        <Link v-if="records.next_page_url" class="mx-btn mx-btn-small" :href="records.next_page_url">{{ t('Next page') }}<ChevronRight :size="18" aria-hidden="true" /></Link>
    </nav>
</template>

<style scoped>
.mx-pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: .75rem; }
.mx-pager .mx-btn-small { min-height: 2.75rem; }
</style>
