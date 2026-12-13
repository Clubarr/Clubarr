<script setup>
import { ArrowDownRight, ArrowRight, ArrowUpRight } from '../../../theme/icons.js';
import { computed } from 'vue';
import { changePct } from '../../support/analytics.js';
import { t } from '../../support/i18n.js';

/**
 * A number card. A value of null reads "Not available" with a hint, never 0.
 * With current and previous it shows the change in words and an arrow.
 * lowerIsBetter flips the colour (failures); the colour never carries it alone.
 */
const props = defineProps({
    label: String, value: [Number, String], icon: [Object, Function], hint: String, detail: String, tone: String,
    current: Number, previous: Number, lowerIsBetter: Boolean,
});
const change = computed(() => changePct(props.current, props.previous));
const unavailable = computed(() => props.value === null || props.value === undefined);
const good = computed(() => (change.value === 0 ? null : (change.value > 0) !== props.lowerIsBetter));
</script>

<template>
    <div class="cx-stat" :class="tone ? `is-${tone}` : null">
        <span class="cx-stat-label"><component :is="icon" v-if="icon" data-icon-role="inline" aria-hidden="true" />{{ label }}</span>
        <strong v-if="!unavailable" class="cx-stat-value">{{ value }}</strong>
        <template v-else>
            <strong class="cx-stat-value ca-na">{{ t('Not available') }}</strong>
            <span v-if="hint" class="cx-stat-detail">{{ hint }}</span>
        </template>
        <span v-if="!unavailable && change !== null" class="ca-delta" :class="good === null ? null : good ? 'is-good' : 'is-bad'">
            <ArrowUpRight v-if="change > 0" data-icon-role="hint" aria-hidden="true" /><ArrowDownRight v-else-if="change < 0" data-icon-role="hint" aria-hidden="true" /><ArrowRight v-else data-icon-role="hint" aria-hidden="true" />
            {{ t(':percent% vs previous period', { percent: (change > 0 ? '+' : '') + change }) }}
        </span>
        <span v-else-if="!unavailable && detail" class="cx-stat-detail">{{ detail }}</span>
    </div>
</template>
