<script setup>
import { Link } from '@inertiajs/vue3';
import { Star } from 'lucide-vue-next';

defineProps({ item: Object, active: Boolean, currentPage: Boolean, pinned: Boolean, canPin: Boolean, saving: Boolean, badge: Number, collapsed: Boolean });
defineEmits(['pin']);
</script>

<template>
    <div class="cx-nav-row">
        <a v-if="item.external" class="cx-nav-link" :href="item.url" target="_blank" rel="noopener noreferrer" :title="collapsed ? item.label : undefined">
            <component :is="item.icon" :size="18" aria-hidden="true" /><span class="cx-nav-label">{{ item.label }}</span><span class="sr-only"> (opens in a new tab)</span>
        </a>
        <Link v-else class="cx-nav-link" :href="item.url" :title="collapsed ? item.label : undefined"
            :aria-current="currentPage ? 'page' : undefined" :data-active="active ? 'true' : undefined">
            <component :is="item.icon" :size="18" aria-hidden="true" /><span class="cx-nav-label">{{ item.label }}</span>
            <span v-if="badge > 0" class="cx-nav-count" :aria-label="`${badge} waiting`">{{ badge > 99 ? '99+' : badge }}</span>
        </Link>
        <button v-if="canPin" type="button" class="cx-nav-pin" :aria-pressed="pinned"
            :aria-label="(pinned ? 'Remove favorite: ' : 'Add favorite: ') + item.label"
            :title="(pinned ? 'Remove favorite: ' : 'Add favorite: ') + item.label" :disabled="saving" @click="$emit('pin')">
            <Star :size="15" :fill="pinned ? 'currentColor' : 'none'" aria-hidden="true" />
        </button>
    </div>
</template>
