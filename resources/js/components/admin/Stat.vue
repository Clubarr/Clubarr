<script setup>
import { Link } from '@inertiajs/vue3';
import { number } from '../../support/format.js';

defineProps({ label: String, value: [Number, String], detail: String, icon: [Object, Function], href: String, tone: String });
</script>

<template>
    <component :is="href ? Link : 'div'" class="cx-stat" :class="tone ? `is-${tone}` : null" :href="href">
        <span class="cx-stat-label"><component :is="icon" v-if="icon" data-icon-role="inline" aria-hidden="true" />{{ label }}</span>
        <strong class="cx-stat-value">{{ typeof value === 'number' ? number(value) : (value ?? '—') }}</strong>
        <span v-if="detail" class="cx-stat-detail">{{ detail }}</span>
    </component>
</template>
