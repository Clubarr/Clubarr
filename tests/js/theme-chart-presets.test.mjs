import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { chartGeometry, donutOptions, seriesOptions, heatmapOptions } from '../../resources/theme/charts.js';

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
