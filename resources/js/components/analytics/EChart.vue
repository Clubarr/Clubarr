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
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
    height: { type: Number, default: 260 },
    prefix: { type: String, default: 'cx' },
});

const box = ref(null);
const failed = ref(false);
let echarts;
let chart;
let observer;
let themeObserver;
let media;

function palette() {
    const style = getComputedStyle(box.value);
    const read = (name, fallback) => style.getPropertyValue(`--${props.prefix}-${name}`).trim() || fallback;
    const p = {
        text: read('text', '#222'), muted: read('muted', '#666'), grid: read('chart-grid', read('line', '#ddd')), line: read('line', '#ddd'), surface: read('surface', '#fff'),
        accent: read('chart', read('accent', '#66f')), info: read('info', '#36c'), ok: read('ok', '#183'), warn: read('warn', '#a60'), fail: read('chart-fail', read('fail', '#b32')), off: read('off', read('faint', '#888')),
        font: style.fontFamily,
    };
    p.series = [p.accent, p.info, p.ok, p.warn, p.off];

    return p;
}

function draw() {
    if (!echarts || !box.value) return;
    chart ??= echarts.init(box.value, null, { renderer: 'svg' });
    const p = palette();
    const option = typeof props.option === 'function' ? props.option(p) : props.option;
    chart.setOption({
        animation: !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches, backgroundColor: 'transparent', color: p.series,
        textStyle: { color: p.muted, fontFamily: p.font },
        tooltip: { backgroundColor: p.surface, borderColor: p.line, textStyle: { color: p.text, fontFamily: p.font, fontSize: 12 }, confine: true },
        ...option,
    }, true);
    chart.resize();
}

onMounted(async () => {
    try {
        echarts = await load();
    } catch {
        failed.value = true;

        return;
    }
    draw();
    observer = new ResizeObserver(() => chart?.resize());
    observer.observe(box.value);
    // The theme switch changes an attribute on <html>; the system setting is a media query.
    themeObserver = new MutationObserver(draw);
    themeObserver.observe(document.documentElement, { attributes: true });
    media = window.matchMedia?.('(prefers-color-scheme: dark)');
    media?.addEventListener?.('change', draw);
});
watch(() => [props.option, props.table], draw, { deep: true });
onBeforeUnmount(() => {
    observer?.disconnect();
    themeObserver?.disconnect();
    media?.removeEventListener?.('change', draw);
    chart?.dispose();
    chart = undefined;
});
</script>

<template>
    <figure class="ca-chart">
        <div ref="box" role="img" :aria-label="label" :style="{ height: `${height}px` }" />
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
