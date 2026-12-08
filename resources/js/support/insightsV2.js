// Local projections of authorized, already-returned Insights data. Unknown values stay unknown.
export function periodQuery(period) {
    return period?.range === 'custom'
        ? { range: 'custom', from: period.from.slice(0, 10), to: period.to.slice(0, 10) }
        : { range: period?.range ?? '7d' };
}

const measured = value => typeof value === 'number' && Number.isFinite(value) && value >= 0;

export function rankObserved(rows, key) {
    return [...(rows ?? [])].sort((a, b) => {
        const av = measured(a[key]) ? a[key] : -1;
        const bv = measured(b[key]) ? b[key] : -1;
        return bv - av || String(a.name ?? '').localeCompare(String(b.name ?? ''));
    });
}

export function searchObserved(rows, query = '', status = '') {
    const term = String(query ?? '').trim().toLowerCase();
    return (rows ?? []).filter(row => (!status || row.status === status) &&
        (!term || [row.name, row.type].some(value => String(value ?? '').toLowerCase().includes(term))));
}

export function sectionUrl(url, section) {
    if (!url || !section || section === 'all') return url;
    return url + (url.includes('?') ? '&' : '?') + 'section=' + encodeURIComponent(section);
}

export function coveragePercent(known, total) {
    return measured(known) && measured(total) && total > 0 && known <= total ? Math.round(100 * known / total) : null;
}
