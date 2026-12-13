<script>
// ECharts loads on first use, in its own chunk, with only the charts and
// components Clubarr draws. One promise is shared by every chart on a page.
let loading;
function load() {
    loading ??= Promise.all([
        import('echarts/core'), import('echarts/charts'), import('echarts/components'), import('echarts/renderers'),
    ]).then(([core, charts, components, renderers]) => {
        core.use([charts.LineChart, charts.BarChart, charts.PieChart, charts.HeatmapChart, components.GridComponent, components.TooltipComponent,
            components.LegendComponent, components.VisualMapComponent, components.DatasetComponent, renderers.SVGRenderer]);

        return core;
    });
    loading.catch(() => { loading = undefined; });

    return loading;
}
</script>

<script setup>
import { usePage } from '@inertiajs/vue3';
import { chartBox } from '../../../theme/measurements.js';
import { chartHeight } from '../../../theme/geometry.js';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { palette, chartOptions } from '../../../theme/charts.js';
import { t } from '../../support/i18n.js';

/**
 * A chart drawn by ECharts (SVG), coloured from the page's design tokens.
 * option: an ECharts option, or a function that gets the palette and returns one.
 * table: { head: [..], rows: [[..]] } the same data for screen readers.
 * prefix: "cx" (admin) or "mx" (member side), the token family to read.
 */
const props = defineProps({
    option: { type: [Object, Function], required: true },
    label: { type: String, required: true },
    table: { type: Object, default: null },
    height: { type: Number, default: chartHeight.series },
    prefix: { type: String, default: 'cx' },
});

const page = usePage();
const box = ref(null);
const failed = ref(false);
let echarts;
let chart;
let observer;
let themeObserver;
let media;
let disposed = false;
const motion = typeof matchMedia === 'function' ? matchMedia('(prefers-reduced-motion: reduce)') : null;

function draw() {
    if (disposed || !echarts || !box.value) return;
    try {
        const p = palette(box.value, props.prefix);
        const option = typeof props.option === 'function' ? props.option(p) : props.option;
        const resolved = chartOptions(p, option, motion?.matches || page?.props?.themeMotionEnabled === false);
        chart ??= echarts.init(box.value, null, { renderer: 'svg' });
        chart.setOption(resolved, true);
        chart.resize();
        failed.value = false;
    } catch {
        chart?.dispose();
        chart = undefined;
        failed.value = true;
    }
}

onMounted(async () => {
    try {
        echarts = await load();
    } catch {
        if (!disposed) failed.value = true;

        return;
    }
    if (disposed || !box.value) return;
    draw();
    observer = new ResizeObserver(() => chart?.resize());
    observer.observe(box.value);
    // The theme switch changes an attribute on <html>; the system setting is a media query.
    themeObserver = new MutationObserver(draw);
    themeObserver.observe(document.documentElement, { attributes: true });
    media = window.matchMedia?.('(prefers-color-scheme: dark)');
    motion?.addEventListener?.('change', draw);
    media?.addEventListener?.('change', draw);
});
watch(() => [props.option, props.table, page?.props?.themeMotionEnabled], draw, { deep: true });
onBeforeUnmount(() => {
    disposed = true;
    observer?.disconnect();
    themeObserver?.disconnect();
    motion?.removeEventListener?.('change', draw);
    media?.removeEventListener?.('change', draw);
    chart?.dispose();
    chart = undefined;
});
</script>

<template>
    <figure class="ca-chart">
        <div ref="box" role="img" :aria-label="label" :style="chartBox(height)" />
        <p v-if="failed" class="cx-hint" role="status">{{ t('The chart could not be loaded. The table below has the same numbers.') }}</p>
        <!-- The table in a hidden box: a table itself ignores height and overflow, so .sr-only on it would still take space. -->
        <div v-if="table" :class="failed ? 'cx-table-wrap' : 'sr-only'">
            <table>
                <caption>{{ label }}</caption>
                <thead><tr><th v-for="(h, i) in table.head" :key="i" scope="col">{{ h }}</th></tr></thead>
                <tbody><tr v-for="(row, r) in table.rows" :key="r"><template v-for="(cell, c) in row" :key="c"><th v-if="c === 0" scope="row">{{ cell }}</th><td v-else>{{ cell }}</td></template></tr></tbody>
            </table>
        </div>
    </figure>
</template>
