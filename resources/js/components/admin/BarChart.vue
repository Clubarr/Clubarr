<script setup>
import { anchor } from '../../../theme/measurements.js';
import { chartHeight } from '../../../theme/geometry.js';
import { barFrame, barLayout } from '../../../theme/barChart.js';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { niceMax, number } from '../../support/format.js';

/**
 * A small column chart in SVG: thin bars with a rounded top on one baseline,
 * stacked when there is more than one series (a 2px gap between parts), a
 * recessive grid, a tooltip on hover or focus, a legend for two or more
 * series and a table for screen readers.
 *
 * data: [{ label, values: { [seriesKey]: number } }]
 * series: [{ key, label, tone? }] tone "fail" uses the failure colour.
 */
const props = defineProps({
    data: { type: Array, default: () => [] },
    series: { type: Array, default: () => [{ key: 'value', label: 'Value' }] },
    title: { type: String, required: true },
    height: { type: Number, default: chartHeight.bars },
});

// The drawing follows the real width, so text and bars keep their size.
const box = ref(null);
const width = ref(barFrame.initial);
let observer;
onMounted(() => {
    if (typeof ResizeObserver === 'undefined' || !box.value) return;
    observer = new ResizeObserver(([entry]) => { width.value = Math.max(barFrame.minimum, Math.round(entry.contentRect.width)); });
    observer.observe(box.value);
});
onUnmounted(() => observer?.disconnect());
const active = ref(null);
const { W, pad, plotH, ticks, slot, y, labelEvery, bars } = barLayout(props, width, niceMax);
const tip = computed(() => {
    if (active.value === null) return null;
    const bar = bars.value[active.value];
    const d = props.data[active.value];
    return { left: (bar.cx / W.value) * 100, top: (y(bar.total) / props.height) * 100, label: d.label,
        rows: props.series.map(s => ({ label: s.label, value: number(Number(d.values?.[s.key]) || 0) })) };
});
</script>

<template>
    <figure ref="box" class="cx-chart">
        <svg :viewBox="`0 0 ${W} ${height}`" role="img" :aria-label="title" @mouseleave="active = null">
            <g aria-hidden="true">
                <template v-for="tick in ticks" :key="tick">
                    <line class="cx-grid-line" :x1="pad.left" :x2="W - pad.right" :y1="y(tick)" :y2="y(tick)" />
                    <text :x="pad.left - barFrame.labelOffset" :y="y(tick) + barFrame.baseline" class="cx-axis-value">{{ number(tick) }}</text>
                </template>
                <g v-for="bar in bars" :key="bar.i" class="cx-bar-group">
                    <path v-for="part in bar.parts" :key="part.key" class="cx-bar" :class="part.tone ? `is-${part.tone}` : null" :d="part.d" />
                    <text v-if="bar.i % labelEvery === 0" :x="bar.cx" :y="height - barFrame.inset" class="cx-axis-category">{{ bar.label }}</text>
                    <rect class="cx-bar-hit" :x="bar.cx - slot / 2" :y="pad.top" :width="slot" :height="plotH" @mouseenter="active = bar.i" />
                </g>
            </g>
        </svg>
        <div v-if="tip" class="cx-chart-tip" :style="anchor(tip.left, tip.top)" aria-hidden="true">
            <strong>{{ tip.label }}</strong>
            <span v-for="row in tip.rows" :key="row.label">{{ series.length > 1 ? `${row.label}: ` : '' }}{{ row.value }}</span>
        </div>
        <figcaption v-if="series.length > 1" class="cx-legend">
            <span v-for="s in series" :key="s.key"><i :class="s.tone ? `is-${s.tone}` : null" aria-hidden="true" />{{ s.label }}</span>
        </figcaption>
        <table class="sr-only">
            <caption>{{ title }}</caption>
            <thead><tr><th scope="col">Period</th><th v-for="s in series" :key="s.key" scope="col">{{ s.label }}</th></tr></thead>
            <tbody><tr v-for="d in data" :key="d.label"><th scope="row">{{ d.label }}</th><td v-for="s in series" :key="s.key">{{ Number(d.values?.[s.key]) || 0 }}</td></tr></tbody>
        </table>
    </figure>
</template>
