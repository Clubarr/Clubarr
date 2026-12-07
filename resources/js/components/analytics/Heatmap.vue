<script setup>
import { computed } from 'vue';
import { heatmapMatrix, weekdays } from '../../support/analytics.js';
import { number } from '../../support/format.js';
import { locale, t } from '../../support/i18n.js';
import EChart from './EChart.vue';

/** Plays by weekday (Sunday first) and hour of day. data: [[weekday, hour, plays]] */
const props = defineProps({ data: Array, label: String, prefix: { type: String, default: 'cx' }, height: { type: Number, default: 240 } });
const days = computed(() => weekdays(locale()));
const matrix = computed(() => heatmapMatrix(props.data));
const hours = Array.from({ length: 24 }, (_, h) => String(h).padStart(2, '0'));
const table = computed(() => ({ head: [t('Day'), t('Hour'), t('Plays')], rows: (props.data ?? []).filter(c => c[2] > 0).map(([d, h, n]) => [days.value[d], `${hours[h]}:00`, number(n)]) }));

const option = p => ({
    tooltip: { formatter: ({ value }) => `${days.value[value[1]]} ${hours[value[0]]}:00<br><strong>${t(':count plays', { count: number(value[2]) })}</strong>` },
    grid: { left: 44, right: 8, top: 6, bottom: 40 },
    xAxis: { type: 'category', data: hours, splitArea: { show: false }, axisLabel: { interval: 2, color: p.muted }, axisLine: { lineStyle: { color: p.line } } },
    yAxis: { type: 'category', data: days.value, inverse: true, axisLabel: { color: p.muted }, axisLine: { show: false }, axisTick: { show: false } },
    visualMap: { min: 0, max: Math.max(1, matrix.value.max), calculable: false, orient: 'horizontal', left: 'center', bottom: 0, itemWidth: 10, itemHeight: 90, textStyle: { color: p.muted }, inRange: { color: [p.line, p.accent] } },
    series: [{ type: 'heatmap', data: matrix.value.rows.flatMap((row, d) => row.map((n, h) => [h, d, n])), itemStyle: { borderColor: p.surface, borderWidth: 2, borderRadius: 2 }, emphasis: { itemStyle: { borderColor: p.text } } }],
});
</script>

<template><EChart :option="option" :label="label" :table="table" :height="height" :prefix="prefix" /></template>
