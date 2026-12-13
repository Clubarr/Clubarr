<script setup>
import { chartHeight } from '../../../theme/geometry.js';
import { heatmapOptions } from '../../../theme/charts.js';
import { computed } from 'vue';
import { heatmapMatrix, weekdays } from '../../support/analytics.js';
import { number } from '../../support/format.js';
import { locale, t } from '../../support/i18n.js';
import EChart from './EChart.vue';

/** Plays by weekday (Sunday first) and hour of day. data: [[weekday, hour, plays]] */
const props = defineProps({ data: Array, label: String, prefix: { type: String, default: 'cx' }, height: { type: Number, default: chartHeight.heatmap } });
const days = computed(() => weekdays(locale()));
const matrix = computed(() => heatmapMatrix(props.data));
const hours = Array.from({ length: 24 }, (_, h) => String(h).padStart(2, '0'));
const table = computed(() => ({ head: [t('Day'), t('Hour'), t('Plays')], rows: (props.data ?? []).filter(c => c[2] > 0).map(([d, h, n]) => [days.value[d], `${hours[h]}:00`, number(n)]) }));

const option = p => heatmapOptions(p, days.value, hours, matrix.value, count => t(':count plays', { count: number(count) }));
</script>

<template><EChart :option="option" :label="label" :table="table" :height="height" :prefix="prefix" /></template>
