// These helpers only filter the already authorized, bounded server projections.
const termOf = value => String(value ?? '').trim().toLowerCase();
export function filterDevices(devices, query = '', status = '') {
    const term = termOf(query);
    return (devices ?? []).filter(device => {
        const state = device.blocked ? 'blocked' : device.trusted ? 'trusted' : 'untrusted';
        return (!status || state === status) && (!term || [device.name, device.client, device.platform, device.server].some(value => termOf(value).includes(term)));
    });
}
export function filterRisks(rows, query = '') {
    const term = termOf(query);
    return (rows ?? []).filter(row => !term || termOf(row.member?.name).includes(term));
}
export function riskObservation(at, now) {
    const time = at ? Date.parse(at) : NaN;
    if (!Number.isFinite(time) || time > now) return 'unknown';
    return now - time > 2 * 60 * 60 * 1000 ? 'stale' : 'recent';
}
export function eventQuery(filters, query, extra = {}) {
    const next = { status: filters.status, type: filters.type, severity: filters.severity, q: termOf(query) ? String(query).trim() : undefined, ...extra };
    return Object.fromEntries(Object.entries(next).filter(([, value]) => value));
}
