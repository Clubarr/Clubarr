import { readFileSync, readdirSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import { parse } from 'vue/compiler-sfc';
import test from 'node:test';
import assert from 'node:assert/strict';

test('shared styles come only from the matching Theme Engine module', () => {
    const root = 'resources/js/components';
    for (const name of readdirSync(root, { recursive: true }).filter(name => name.endsWith('.vue'))) {
        const file = join(root, name);
        const { descriptor, errors } = parse(readFileSync(file, 'utf8'), { filename: file });
        assert.deepEqual(errors, []);
        for (const block of descriptor.styles) {
            assert.ok(block.src && !block.content.trim(), file);
            const expected = resolve('resources/theme/components', name.replace(/\.vue$/, '.css'));
            assert.equal(resolve(file, '..', block.src), expected);
            assert.ok(readFileSync(expected, 'utf8').trim(), relative('.', expected));
        }
    }
});

import { anchor, column, meter, tabCount, chartBox } from '../../resources/theme/measurements.js';
import { chartOptions, seriesOptions, donutOptions, heatmapOptions } from '../../resources/theme/charts.js';
import { statusIcon, iconFor } from '../../resources/theme/icons.js';

test('measurements accept numbers only and stay within the plot', () => {
    assert.deepEqual(meter(135), { width: '100%' });
    assert.deepEqual(column(-2), { height: '0%' });
    assert.deepEqual(anchor(NaN, 30), { left: '0%', top: '30%' });
    assert.deepEqual(tabCount(5), { '--mx-tabs': 5 });
    for (const unsafe of ['url(unsafe)', '10; color:red', Infinity, {}, null]) {
        assert.deepEqual(meter(unsafe), { width: '0%' });
        assert.deepEqual(chartBox(unsafe), { height: '260px' });
    }
});

test('theme charts retain real data, accessible motion policy and escaped tooltip labels', () => {
    const p = { accent: '#677099', info: '#353739' };
    const series = seriesOptions(p, { labels: ['a','b'], series: [{ data: [1, null], tone: 'info' }] }, String);
    assert.deepEqual(series.series[0].data, [1, null]);
    assert.equal(series.series[0].itemStyle.color, p.info);
    assert.equal(chartOptions(p, { animation: true }, true).animation, false);
    const donut = donutOptions(p, [{ name: 'a', value: 5 }], String);
    assert.equal(donut.series[0].data[0].value, 5);
    assert.doesNotMatch(donut.tooltip.formatter({ name: '<img>', value: 5, percent: 100 }), /<img>/);
    const heatmap = heatmapOptions(p, ['Monday'], ['00'], { max: 1, rows: [[1]] }, String);
    assert.deepEqual(heatmap.series[0].data, [[0, 0, 1]]);
    assert.equal(statusIcon('constructor'), statusIcon('info'));
    assert.equal(iconFor('__proto__', 'constructor'), iconFor('other', 'action'));
});
