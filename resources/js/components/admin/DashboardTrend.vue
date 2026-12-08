<script setup>
import { computed, ref, watch } from 'vue';
import BarChart from './BarChart.vue';
import { number } from '../../support/format.js';
import { trendWindow } from '../../support/dashboardTrends.js';

const props = defineProps({
    rows: { type: Array, default: () => [] },
    series: { type: Array, required: true },
    title: { type: String, required: true },
    unit: { type: String, required: true },
    ranges: { type: Array, required: true },
});
const range = ref(props.ranges.at(-1));
const selected = ref(null);
const window = computed(() => trendWindow(props.rows, props.series, range.value));
const inspected = computed(() => window.value.rows[selected.value ?? window.value.rows.length - 1]);
const comparison = computed(() => window.value.comparison);
const signed = value => value > 0 ? '+' + number(value) : number(value);
watch([range, () => props.rows], () => { selected.value = null; });
</script>

<template>
    <div class="trend-content">
        <label class="trend-range">
            <span class="cx-hint">Calendar periods</span>
            <select v-model.number="range" :aria-label="title + ' range'">
                <option v-for="size in ranges" :key="size" :value="size">{{ size }} {{ unit }}</option>
            </select>
        </label>
        <div class="trend-total">
            <strong>{{ number(window.total) }}</strong>
            <span class="cx-hint">Recorded total · {{ window.rows.length }} {{ unit }}</span>
        </div>
        <p class="cx-hint">The current period is partial and excluded from comparisons.</p>
        <BarChart v-if="window.total !== null" :key="range" :data="window.rows" :series="series" :title="title + ' · ' + range + ' ' + unit" />
        <p v-else class="cx-hint">No complete counts available for this range.</p>
        <div class="trend-comparison">
            <template v-if="comparison">
                <strong>{{ signed(comparison.delta) }}<template v-if="comparison.percent !== null"> ({{ signed(comparison.percent) }}%)</template></strong>
                <span>Last {{ comparison.count }} completed {{ unit }} vs previous {{ comparison.count }}</span>
                <span>{{ number(comparison.current) }} vs {{ number(comparison.previous) }}<template v-if="comparison.percent === null"> · zero baseline, percentage unavailable</template></span>
            </template>
            <span v-else>Not enough completed periods for an equal-length comparison.</span>
        </div>
        <div v-if="window.rows.length" class="trend-inspect">
            <label>
                <span>Inspect period</span>
                <select :value="selected ?? window.rows.length - 1" :aria-label="title + ' inspect period'" @change="selected = Number($event.target.value)">
                    <option v-for="(row, index) in window.rows" :key="index" :value="index">{{ row.label }}{{ index === window.rows.length - 1 ? ' (current)' : '' }}</option>
                </select>
            </label>
            <dl v-if="inspected" aria-live="polite">
                <div v-for="item in series" :key="item.key"><dt>{{ item.label }}</dt><dd>{{ number(inspected.values?.[item.key]) }}</dd></div>
            </dl>
        </div>
    </div>
</template>

<style scoped>
.trend-content { display: grid; gap: .75rem; min-width: 0; }
.trend-content p { margin: 0; }
.trend-range { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .45rem; }
.trend-range select, .trend-inspect select { min-height: 44px; max-width: 100%; }
.trend-total { display: grid; gap: .2rem; }
.trend-total strong { font-size: clamp(1.7rem, 3vw, 2.2rem); font-variant-numeric: tabular-nums; }
.trend-comparison { display: grid; gap: .3rem; padding: .7rem; border: 1px solid var(--cx-line); border-radius: .6rem; background: var(--cx-surface-2); color: var(--cx-muted); font-size: .78rem; overflow-wrap: anywhere; }
.trend-comparison strong { color: var(--cx-text); font-size: 1.1rem; }
.trend-inspect { display: grid; gap: .5rem; border-top: 1px solid var(--cx-line); padding-top: .65rem; }
.trend-inspect label { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .4rem; font-size: .8rem; }
.trend-inspect dl { margin: 0; display: grid; gap: .35rem; }
.trend-inspect dl > div { display: flex; justify-content: space-between; gap: .5rem; }
.trend-inspect dt { color: var(--cx-muted); font-size: .8rem; }
.trend-inspect dd { margin: 0; font-weight: 650; }
</style>
