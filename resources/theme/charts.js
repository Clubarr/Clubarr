export const donutOptions = (p, items, number) => ({
    tooltip: { trigger: 'item', formatter: ({ name, value, percent: pc }) => `${name.replace(/</g, '&lt;')}<br><strong>${number(value)}</strong> (${Math.round(pc)}%)` },
    series: [{ type: 'pie', radius: ['58%', '84%'], avoidLabelOverlap: true, label: { show: false }, itemStyle: { borderColor: p.surface, borderWidth: 2, borderRadius: 3 },
        data: items.filter(i => i.value > 0).map(i => ({ name: i.name, value: i.value, itemStyle: { color: p[i.tone ?? 'accent'] } })) }],
});

export const seriesOptions = (p, props, number) => ({
    grid: { left: 8, right: 8, top: props.series.length > 1 ? 36 : 12, bottom: 4, containLabel: true },
    legend: props.series.length > 1 ? { top: 0, left: 0, icon: 'roundRect', itemWidth: 10, itemHeight: 10, textStyle: { color: p.muted } } : undefined,
    tooltip: { trigger: 'axis', axisPointer: { type: 'line', lineStyle: { color: p.line } } },
    xAxis: { type: 'category', data: props.labels, boundaryGap: props.series.some(s => s.type === 'bar'), axisLine: { lineStyle: { color: p.line } }, axisTick: { show: false }, axisLabel: { color: p.muted, hideOverlap: true } },
    yAxis: [0, ...(props.series.some(s => s.axis === 1) ? [1] : [])].map(i => ({ type: 'value', minInterval: 1, splitLine: { show: i === 0, lineStyle: { color: p.grid } }, axisLabel: { color: p.muted, formatter: v => number(v) + props.unit } })),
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

export const heatmapOptions = (p, days, hours, matrix, plays) => ({
    tooltip: { formatter: ({ value }) => `${days[value[1]]} ${hours[value[0]]}:00<br><strong>${plays(value[2])}</strong>` },
    grid: { left: 44, right: 8, top: 6, bottom: 40 },
    xAxis: { type: 'category', data: hours, splitArea: { show: false }, axisLabel: { interval: 2, color: p.muted }, axisLine: { lineStyle: { color: p.line } } },
    yAxis: { type: 'category', data: days, inverse: true, axisLabel: { color: p.muted }, axisLine: { show: false }, axisTick: { show: false } },
    visualMap: { min: 0, max: Math.max(1, matrix.max), calculable: false, orient: 'horizontal', left: 'center', bottom: 0, itemWidth: 10, itemHeight: 90, textStyle: { color: p.muted }, inRange: { color: [p.line, p.accent] } },
    series: [{ type: 'heatmap', data: matrix.rows.flatMap((row, d) => row.map((n, h) => [h, d, n])), itemStyle: { borderColor: p.surface, borderWidth: 2, borderRadius: 2 }, emphasis: { itemStyle: { borderColor: p.text } } }],
});

export function palette(box, prefix) {
    const style = getComputedStyle(box);
    const read = (name, fallback) => style.getPropertyValue(`--${prefix}-${name}`).trim() || fallback;
    const p = {
        text: read('text', '#222'), muted: read('muted', '#666'), grid: read('chart-grid', read('line', '#ddd')), line: read('line', '#ddd'), surface: read('surface', '#fff'),
        accent: read('chart', read('accent', '#66f')), info: read('info', '#36c'), ok: read('ok', '#183'), warn: read('warn', '#a60'), fail: read('chart-fail', read('fail', '#b32')), off: read('off', read('faint', '#888')),
        font: style.fontFamily,
    };
    p.series = [p.accent, p.info, p.ok, p.warn, p.off];

    return p;
}

export function chartOptions(p, option, reducedMotion) {
    return {
        backgroundColor: 'transparent', color: p.series,
        textStyle: { color: p.muted, fontFamily: p.font },
        tooltip: { backgroundColor: p.surface, borderColor: p.line, textStyle: { color: p.text, fontFamily: p.font, fontSize: 12 }, confine: true },
        ...option,
        animation: reducedMotion ? false : option.animation ?? true,
    };
}
