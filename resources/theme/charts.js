// Read only bounded geometry values from the resolved theme. Legacy themes use these defaults.
export function chartGeometry(read = () => '') {
    const number = (key, fallback, min, max) => {
        const raw = read(key);
        if (typeof raw !== 'string' || !/^\d+(?:\.\d+)?$/.test(raw.trim())) return fallback;
        const value = Number(raw);
        return Number.isFinite(value) && value >= min && value <= max ? value : fallback;
    };
    const inner = number('chart-donut-inner', 58, 30, 80);
    const outer = number('chart-donut-outer', 84, 65, 95);
    return {
        donutRadius: outer - inner >= 10 ? [inner + '%', outer + '%'] : ['58%', '84%'],
        donutRadiusCorner: number('chart-donut-corner', 3, 0, 8),
        lineWidth: number('chart-line-width', 2, 1, 4),
        symbolSize: number('chart-symbol-size', 6, 4, 12),
        markedSize: number('chart-marked-size', 9, 6, 16),
        barWidth: number('chart-bar-width', 28, 12, 48),
        barCorner: number('chart-bar-corner', 3, 0, 8),
        areaOpacity: number('chart-area-opacity', .12, 0, .35),
        heatmapCorner: number('chart-heatmap-corner', 2, 0, 8),
    };
}
const defaultGeometry = chartGeometry();
const geometry = p => p.geometry ?? defaultGeometry;
const supportedSeries = new Set(['line', 'bar', 'pie', 'heatmap']);
const htmlEntities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => htmlEntities[char]);

export const donutOptions = (p, items, number) => ({
    tooltip: { trigger: 'item', formatter: ({ name, value, percent: pc }) => `${escapeHtml(name)}<br><strong>${escapeHtml(number(value))}</strong> (${Math.round(pc)}%)` },
    series: [{ type: 'pie', radius: geometry(p).donutRadius, avoidLabelOverlap: true, label: { show: false }, itemStyle: { borderColor: p.surface, borderWidth: 2, borderRadius: geometry(p).donutRadiusCorner },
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
            symbolSize: geometry(p).symbolSize, itemStyle: { color, borderRadius: line ? 0 : [geometry(p).barCorner, geometry(p).barCorner, 0, 0] }, lineStyle: line ? { width: geometry(p).lineWidth, color } : undefined, areaStyle: s.area ? { color, opacity: geometry(p).areaOpacity } : undefined,
            barMaxWidth: geometry(p).barWidth, connectNulls: false,
            data: s.data.map((v, i) => (s.marks?.[i] ? { value: v, symbolSize: geometry(p).markedSize, itemStyle: { color: p[s.marks[i]] ?? p.fail } } : v)),
        };
    }),
});

export const heatmapOptions = (p, days, hours, matrix, plays) => ({
    tooltip: { formatter: ({ value }) => `${escapeHtml(days[value[1]])} ${escapeHtml(hours[value[0]])}:00<br><strong>${escapeHtml(plays(value[2]))}</strong>` },
    grid: { left: 44, right: 8, top: 6, bottom: 40 },
    xAxis: { type: 'category', data: hours, splitArea: { show: false }, axisLabel: { interval: 2, color: p.muted }, axisLine: { lineStyle: { color: p.line } } },
    yAxis: { type: 'category', data: days, inverse: true, axisLabel: { color: p.muted }, axisLine: { show: false }, axisTick: { show: false } },
    visualMap: { min: 0, max: Math.max(1, matrix.max), calculable: false, orient: 'horizontal', left: 'center', bottom: 0, itemWidth: 10, itemHeight: 90, textStyle: { color: p.muted }, inRange: { color: [p.line, p.accent] } },
    series: [{ type: 'heatmap', data: matrix.rows.flatMap((row, d) => row.map((n, h) => [h, d, n])), itemStyle: { borderColor: p.surface, borderWidth: 2, borderRadius: geometry(p).heatmapCorner }, emphasis: { itemStyle: { borderColor: p.text } } }],
});

export function palette(box, prefix) {
    const style = getComputedStyle(box);
    const read = (name, fallback) => style.getPropertyValue(`--${prefix}-${name}`).trim() || fallback;
    const p = {
        text: read('text', '#222'), muted: read('muted', '#666'), grid: read('chart-grid', read('line', '#ddd')), line: read('line', '#ddd'), surface: read('surface', '#fff'),
        accent: read('chart', read('accent', '#66f')), info: read('info', '#36c'), ok: read('ok', '#183'), warn: read('warn', '#a60'), fail: read('chart-fail', read('fail', '#b32')), off: read('off', read('faint', '#888')),
        font: style.fontFamily,
        geometry: chartGeometry(key => style.getPropertyValue('--v3-' + key).trim()),
    };
    p.series = [p.accent, p.info, p.ok, p.warn, p.off];

    return p;
}

export function chartOptions(p, option, reducedMotion) {
    // Only the four explicitly registered chart types may reach ECharts.
    const series = option.series == null ? [] : Array.isArray(option.series) ? option.series : [option.series];
    if (series.some(item => !supportedSeries.has(item?.type))) throw Error('Unsupported chart series');
    return {
        backgroundColor: 'transparent', color: p.series,
        textStyle: { color: p.muted, fontFamily: p.font },
        tooltip: { backgroundColor: p.surface, borderColor: p.line, textStyle: { color: p.text, fontFamily: p.font, fontSize: 12 }, confine: true },
        ...option,
        animation: reducedMotion ? false : option.animation ?? true,
    };
}
