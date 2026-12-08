// The dashboard receives oldest-first calendar buckets, with the current
// (possibly incomplete) bucket last. Never compare a partial bucket to a full one.
function sum(rows, series) {
    if (!rows.length || !series.length) return null;
    let total = 0;
    for (const row of rows) {
        for (const item of series) {
            const value = row?.values?.[item.key];
            if (!Number.isInteger(value) || value < 0) return null;
            total += value;
        }
    }
    return total;
}

export function trendWindow(rows, series, range) {
    const source = Array.isArray(rows) ? rows : [];
    const size = Number.isInteger(range) && range > 0 ? range : source.length;
    const visible = source.slice(-size);
    const total = sum(visible, series);
    const count = size - 1;
    let comparison = null;
    if (count > 0 && source.length >= 2 * count + 1) {
        const completed = source.slice(0, -1);
        const current = sum(completed.slice(-count), series);
        const previous = sum(completed.slice(-2 * count, -count), series);
        if (current !== null && previous !== null) {
            const delta = current - previous;
            comparison = { count, current, previous, delta, percent: previous > 0 ? Math.round(delta / previous * 100) : null };
        }
    }
    return { rows: visible, total, comparison };
}
