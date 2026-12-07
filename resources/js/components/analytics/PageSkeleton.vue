<script setup>
import { t } from '../../support/i18n.js';
import Skeleton from '../admin/Skeleton.vue';
import Panel from '../admin/Panel.vue';

// What shows while a deferred summary is on its way: card shapes, not a spinner.
defineProps({ cards: { type: Number, default: 6 }, panels: { type: Number, default: 2 } });
</script>

<template>
    <div class="cx-auto" aria-busy="true">
        <div class="cx-stats"><div v-for="n in cards" :key="n" class="cx-stat"><Skeleton :lines="2" :label="t('Loading…')" /></div></div>
        <div class="cx-grid cx-grid-2"><Panel v-for="n in panels" :key="n"><Skeleton :lines="6" :label="t('Loading…')" /></Panel></div>
    </div>
</template>
