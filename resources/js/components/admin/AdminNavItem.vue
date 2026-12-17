<script setup>
import { Link } from '@inertiajs/vue3';
import { Star } from '../../../theme/icons.js';

import { t } from '../../support/i18n.js';

const props = defineProps({ item: Object, active: Boolean, currentPage: Boolean, pinned: Boolean, canPin: Boolean, saving: Boolean, badge: Number, collapsed: Boolean });
defineEmits(['pin']);
function pinLabel() {
    return props.pinned ? t('Remove favorite: :page', { page: props.item.label }) : t('Add favorite: :page', { page: props.item.label });
}
</script>

<template>
    <div class="cx-nav-row">
        <a v-if="item.external" class="cx-nav-link" :href="item.url" target="_blank" rel="noopener noreferrer" :title="collapsed ? item.label : undefined">
            <component :is="item.icon" data-icon-role="navigation" aria-hidden="true" /><span class="cx-nav-label">{{ item.label }}</span><span class="sr-only"> ({{ t('opens in a new tab') }})</span>
        </a>
        <Link v-else class="cx-nav-link" :href="item.url" :title="collapsed ? item.label : undefined"
            :aria-current="currentPage ? 'page' : undefined" :data-active="active ? 'true' : undefined">
            <component :is="item.icon" data-icon-role="navigation" aria-hidden="true" /><span class="cx-nav-label">{{ item.label }}</span>
            <span v-if="badge > 0" class="cx-nav-count" :aria-label="t(':count waiting', { count: badge })">{{ badge > 99 ? '99+' : badge }}</span>
        </Link>
        <button v-if="canPin" type="button" class="cx-nav-pin" :aria-pressed="pinned"
            :aria-label="pinLabel()"
            :title="pinLabel()" :disabled="saving" @click="$emit('pin')">
            <Star data-icon-role="inline" aria-hidden="true" />
        </button>
    </div>
</template>
