import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { chartGeometry, donutOptions, seriesOptions, heatmapOptions, chartOptions } from '../../resources/theme/charts.js';

const presets = JSON.parse(readFileSync(new URL('../../resources/theme/presets.json', import.meta.url), 'utf8'));
const palette = { surface: '#fff', accent: '#654321', muted: '#444', line: '#ddd', grid: '#ddd', text: '#111', fail: '#b32' };
const options = geometry => {
    const p = { ...palette, geometry };
    return {
        donut: donutOptions(p, [{ name: 'Example', value: 1 }], String).series[0],
        series: seriesOptions(p, { labels: ['A'], series: [{ name: 'Line', data: [1], area: true }, { name: 'Bar', type: 'bar', data: [2] }] }, String).series,
        heatmap: heatmapOptions(p, ['Mon'], [0], { max: 1, rows: [[1]] }, String).series[0],
    };
};

test('legacy charts retain their existing geometry', () => {
    const { donut, series, heatmap } = options(chartGeometry(() => ''));
    assert.deepEqual(donut.radius, ['58%', '84%']);
    assert.equal(donut.itemStyle.borderRadius, 3);
    assert.equal(series[0].lineStyle.width, 2);
    assert.equal(series[0].symbolSize, 6);
    assert.equal(series[0].areaStyle.opacity, .12);
    assert.equal(series[1].barMaxWidth, 28);
    assert.equal(heatmap.itemStyle.borderRadius, 2);
});

test('V3 presets actually change rendered chart geometry', () => {
    const compact = options(chartGeometry(key => presets.compact[key] ?? ''));
    const editorial = options(chartGeometry(key => presets.editorial[key] ?? ''));
    assert.notDeepEqual(compact.donut.radius, editorial.donut.radius);
    assert.notEqual(compact.series[0].lineStyle.width, editorial.series[0].lineStyle.width);
    assert.notEqual(compact.series[0].symbolSize, editorial.series[0].symbolSize);
    assert.notEqual(compact.series[1].barMaxWidth, editorial.series[1].barMaxWidth);
    assert.notEqual(compact.heatmap.itemStyle.borderRadius, editorial.heatmap.itemStyle.borderRadius);
});

test('invalid chart values fail back to safe defaults', () => {
    const fallback = chartGeometry(() => '');
    assert.deepEqual(chartGeometry(() => 'url(https://example.com)'), fallback);
    assert.deepEqual(chartGeometry(() => '999999'), fallback);
    const invalidRadii = chartGeometry(key => ({ 'chart-donut-inner': '80', 'chart-donut-outer': '65' })[key] ?? '');
    assert.deepEqual(invalidRadii.donutRadius, fallback.donutRadius);
});

test('chart options reject unsupported series including the distinct ECharts Lines type', () => {
    const p = { ...palette, series: ['#654321'] };
    for (const type of ['line', 'bar', 'pie', 'heatmap']) {
        assert.equal(chartOptions(p, { series: [{ type }] }, true).series[0].type, type);
    }
    for (const type of ['lines', 'custom', 'map', 'unknown']) {
        assert.throws(() => chartOptions(p, { series: [{ type }] }, false), /Unsupported chart series/);
    }
    assert.throws(() => chartOptions(p, { series: { type: 'lines' } }, false), /Unsupported chart series/);
});

test('custom tooltip formatters escape data while retaining shipped markup', () => {
    const name = '<tag attr="x">&';
    const pie = donutOptions(palette, [{ name, value: 1 }], String);
    assert.equal(pie.tooltip.formatter({ name, value: 1, percent: 100 }), '&lt;tag attr=&quot;x&quot;&gt;&amp;<br><strong>1</strong> (100%)');
    const heatmap = heatmapOptions(palette, [name], [0], { max: 1, rows: [[1]] }, String);
    assert.equal(heatmap.tooltip.formatter({ value: [0, 0, 1] }), '&lt;tag attr=&quot;x&quot;&gt;&amp; 0:00<br><strong>1</strong>');
});

test('chart dependency stays on a patched release and the lock agrees with the manifest', () => {
    const manifest = JSON.parse(readFileSync(new URL('../../package.json', import.meta.url), 'utf8'));
    const lock = JSON.parse(readFileSync(new URL('../../package-lock.json', import.meta.url), 'utf8'));
    const echarts = lock.packages['node_modules/echarts'];
    const zrender = lock.packages['node_modules/zrender'];
    const [major, minor] = echarts.version.split('.').map(Number);
    assert.ok(major > 6 || (major === 6 && minor >= 1), 'CVE-2026-45249 requires ECharts >= 6.1.0');
    assert.equal(lock.packages[''].dependencies.echarts, manifest.dependencies.echarts);
    assert.equal(echarts.dependencies.zrender, zrender.version);
    assert.match(echarts.integrity, /^sha512-/);
    assert.match(zrender.integrity, /^sha512-/);
});
