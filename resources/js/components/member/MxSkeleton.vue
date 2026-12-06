<script setup>
import { t } from '../../support/i18n.js';

// Placeholder while a deferred section loads; announced once as busy.
defineProps({ lines: { type: Number, default: 3 }, posters: { type: Number, default: 0 }, label: String });
</script>

<template>
    <div class="mx-skel" aria-busy="true" role="status">
        <span class="mx-sr">{{ label ?? t('Loading…') }}</span>
        <div v-if="posters" class="mx-skel-row" aria-hidden="true"><span v-for="n in posters" :key="n" class="mx-skel-poster" /></div>
        <template v-else><span v-for="n in lines" :key="n" class="mx-skel-line" aria-hidden="true" /></template>
    </div>
</template>
