<script setup>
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
    height: { type: Number, default: 160 },
});

// The drawing follows the real width, so text and bars keep their size.
const box = ref(null);
const width = ref(600);
let observer;
onMounted(() => {
    if (typeof ResizeObserver === 'undefined' || !box.value) return;
    observer = new ResizeObserver(([entry]) => { width.value = Math.max(240, Math.round(entry.contentRect.width)); });
    observer.observe(box.value);
});
onUnmounted(() => observer?.disconnect());
const W = computed(() => width.value);
const pad = { top: 8, right: 4, bottom: 20, left: 30 };
const plotH = computed(() => props.height - pad.top - pad.bottom);
const totals = computed(() => props.data.map(d => props.series.reduce((sum, s) => sum + (Number(d.values?.[s.key]) || 0), 0)));
const max = computed(() => niceMax(Math.max(0, ...totals.value)));
const ticks = computed(() => [0, 1, 2, 3, 4].map(i => (max.value / 4) * i));
const slot = computed(() => (W.value - pad.left - pad.right) / Math.max(1, props.data.length));
const barW = computed(() => Math.max(3, Math.min(28, slot.value * 0.56)));
const y = v => pad.top + plotH.value - (v / max.value) * plotH.value;
const labelEvery = computed(() => Math.ceil(props.data.length / Math.max(2, Math.floor((W.value - pad.left) / 56))));
const active = ref(null);

/** Rounded top only on the highest part of a stack, flat at the baseline. */
function path(x, top, bottom, w, rounded) {
    const h = bottom - top;
    if (h <= 0) return '';
    const r = rounded ? Math.min(4, w / 2, h) : 0;
    return `M${x},${bottom}V${top + r}${r ? `Q${x},${top} ${x + r},${top}` : ''}H${x + w - r}${r ? `Q${x + w},${top} ${x + w},${top + r}` : ''}V${bottom}Z`;
}

const bars = computed(() => props.data.map((d, i) => {
    const x = pad.left + slot.value * i + (slot.value - barW.value) / 2;
    let base = 0;
    const parts = [];
    const present = props.series.filter(s => (Number(d.values?.[s.key]) || 0) > 0);
    present.forEach((s, index) => {
        const v = Number(d.values[s.key]);
        const bottom = y(base) - (index > 0 ? 2 : 0);
        base += v;
        const top = y(base);
        parts.push({ key: s.key, tone: s.tone, d: path(x, Math.min(top, bottom), bottom, barW.value, index === present.length - 1) });
    });
    return { i, x, label: d.label, total: totals.value[i], parts, cx: x + barW.value / 2 };
}));
const tip = computed(() => {
    if (active.value === null) return null;
    const bar = bars.value[active.value];
    const d = props.data[active.value];
    return { left: `${(bar.cx / W.value) * 100}%`, top: `${(y(bar.total) / props.height) * 100}%`, label: d.label,
        rows: props.series.map(s => ({ label: s.label, value: number(Number(d.values?.[s.key]) || 0) })) };
});
</script>

<template>
    <figure ref="box" class="cx-chart" style="margin: 0">
        <svg :viewBox="`0 0 ${W} ${height}`" role="img" :aria-label="title" @mouseleave="active = null">
            <g aria-hidden="true">
                <template v-for="tick in ticks" :key="tick">
                    <line class="cx-grid-line" :x1="pad.left" :x2="W - pad.right" :y1="y(tick)" :y2="y(tick)" />
                    <text :x="pad.left - 6" :y="y(tick) + 3" text-anchor="end">{{ number(tick) }}</text>
                </template>
                <g v-for="bar in bars" :key="bar.i" class="cx-bar-group">
                    <path v-for="part in bar.parts" :key="part.key" class="cx-bar" :class="part.tone ? `is-${part.tone}` : null" :d="part.d" />
                    <text v-if="bar.i % labelEvery === 0" :x="bar.cx" :y="height - 5" text-anchor="middle">{{ bar.label }}</text>
                    <rect class="cx-bar-hit" :x="bar.cx - slot / 2" :y="pad.top" :width="slot" :height="plotH" @mouseenter="active = bar.i" />
                </g>
            </g>
        </svg>
        <div v-if="tip" class="cx-chart-tip" :style="{ left: tip.left, top: tip.top }" aria-hidden="true">
            <strong>{{ tip.label }}</strong>
            <span v-for="row in tip.rows" :key="row.label" style="display: block">{{ series.length > 1 ? `${row.label}: ` : '' }}{{ row.value }}</span>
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
