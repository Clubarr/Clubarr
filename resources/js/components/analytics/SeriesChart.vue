<script setup>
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
    labels: Array, series: Array, label: String, height: { type: Number, default: 260 }, prefix: { type: String, default: 'cx' }, unit: { type: String, default: '' },
    seriesLabel: { type: String, default: '' },
});
const table = computed(() => ({ head: [props.seriesLabel || t('Period'), ...props.series.map(s => s.name)], rows: props.labels.map((l, i) => [l, ...props.series.map(s => number(s.data[i]))]) }));
const dual = computed(() => props.series.some(s => s.axis === 1));

const option = p => ({
    grid: { left: 8, right: 8, top: props.series.length > 1 ? 36 : 12, bottom: 4, containLabel: true },
    legend: props.series.length > 1 ? { top: 0, left: 0, icon: 'roundRect', itemWidth: 10, itemHeight: 10, textStyle: { color: p.muted } } : undefined,
    tooltip: { trigger: 'axis', axisPointer: { type: 'line', lineStyle: { color: p.line } } },
    xAxis: { type: 'category', data: props.labels, boundaryGap: props.series.some(s => s.type === 'bar'), axisLine: { lineStyle: { color: p.line } }, axisTick: { show: false }, axisLabel: { color: p.muted, hideOverlap: true } },
    yAxis: [0, ...(dual.value ? [1] : [])].map(i => ({ type: 'value', minInterval: 1, splitLine: { show: i === 0, lineStyle: { color: p.grid } }, axisLabel: { color: p.muted, formatter: v => number(v) + props.unit } })),
    series: props.series.map(s => {
        const color = p[s.tone ?? 'accent'] ?? p.accent;
        const line = (s.type ?? 'line') === 'line';

        return {
            name: s.name, type: s.type ?? 'line', yAxisIndex: s.axis ?? 0, stack: s.stack, smooth: line ? .25 : undefined, showSymbol: line ? Object.keys(s.marks ?? {}).length > 0 || props.labels.length < 25 : undefined,
            symbolSize: 6, itemStyle: { color, borderRadius: line ? 0 : [3, 3, 0, 0] }, lineStyle: line ? { width: 2, color } : undefined, areaStyle: s.area ? { color, opacity: .12 } : undefined,
            barMaxWidth: 28, connectNulls: false,
            data: s.data.map((v, i) => (s.marks?.[i] ? { value: v, symbolSize: 9, itemStyle: { color: p[s.marks[i]] ?? p.fail } } : v)),
        };
    }),
});
</script>

<template><EChart :option="option" :label="label" :table="table" :height="height" :prefix="prefix" /></template>
