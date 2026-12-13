<script setup>
import { chartHeight } from '../../../theme/geometry.js';
import { seriesOptions } from '../../../theme/charts.js';
import { computed } from 'vue';
import { number } from '../../support/format.js';
import { t } from '../../support/i18n.js';
import EChart from './EChart.vue';

/**
 * Lines and columns over labelled steps.
 * series: [{ name, data: [n|null], type?: 'line'|'bar', area?, tone?: 'accent'|'info'|'ok'|'warn'|'fail', axis?: 0|1, stack?, marks?: { [index]: tone } }]
 * Null points are gaps, not zeros. marks colour single points (a server that was down).
 */
const props = defineProps({
    labels: Array, series: Array, label: String, height: { type: Number, default: chartHeight.series }, prefix: { type: String, default: 'cx' }, unit: { type: String, default: '' },
    seriesLabel: { type: String, default: '' },
});
const table = computed(() => ({ head: [props.seriesLabel || t('Period'), ...props.series.map(s => s.name)], rows: props.labels.map((l, i) => [l, ...props.series.map(s => number(s.data[i]))]) }));

const option = p => seriesOptions(p, props, number);
</script>

<template><EChart :option="option" :label="label" :table="table" :height="height" :prefix="prefix" /></template>
