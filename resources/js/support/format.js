// Small formatting helpers for the admin pages. They take ISO times and plain
// numbers from the server and never throw on null: a missing value reads "—".

const DASH = '—';

export function number(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) return DASH;
    return new Intl.NumberFormat().format(Number(value));
}

export function bytes(value) {
    if (value === null || value === undefined) return DASH;
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let size = Number(value);
    let unit = 0;
    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit++;
    }
    return `${size >= 10 || unit === 0 ? Math.round(size) : size.toFixed(1)} ${units[unit]}`;
}

export function duration(ms) {
    if (ms === null || ms === undefined) return DASH;
    if (ms < 1000) return `${Math.round(ms)} ms`;
    const seconds = ms / 1000;
    if (seconds < 60) return `${seconds.toFixed(seconds < 10 ? 1 : 0)} s`;
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return `${minutes} min ${Math.round(seconds % 60)} s`;
    return `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
}

export function seconds(value) {
    return value === null || value === undefined ? DASH : duration(value * 1000);
}

export function dateTime(iso) {
    if (!iso) return DASH;
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return DASH;
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

export function date(iso) {
    if (!iso) return DASH;
    const value = new Date(iso);
    return Number.isNaN(value.getTime()) ? DASH : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(value);
}

/** "3 min ago", "in 2 h": `now` can be given for tests. */
export function relative(iso, now = Date.now()) {
    if (!iso) return DASH;
    const then = new Date(iso).getTime();
    if (Number.isNaN(then)) return DASH;
    const diff = Math.round((then - now) / 1000);
    const abs = Math.abs(diff);
    const steps = [[60, 'second', 1], [3600, 'minute', 60], [86400, 'hour', 3600], [604800, 'day', 86400], [2629800, 'week', 604800], [31557600, 'month', 2629800], [Infinity, 'year', 31557600]];
    const [, unit, size] = steps.find(([limit]) => abs < limit);
    const format = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto', style: 'short' });
    return format.format(Math.round(diff / size), unit);
}

export const STATUS_LABELS = { ok: 'Healthy', warn: 'Warning', fail: 'Failing', off: 'Off', info: 'Info' };

export function statusLabel(status) {
    return STATUS_LABELS[status] ?? 'Unknown';
}

/** The worst of several statuses: fail > warn > ok/off. */
export function worst(statuses) {
    const order = { ok: 0, off: 0, info: 0, warn: 1, fail: 2 };
    return statuses.reduce((current, next) => ((order[next] ?? 0) > (order[current] ?? 0) ? next : current), 'ok');
}

/** Rounded maximum for a chart axis, with 4 even steps. */
export function niceMax(value) {
    if (!value || value <= 4) return 4;
    const magnitude = 10 ** Math.floor(Math.log10(value));
    const step = [1, 2, 2.5, 5, 10].map(m => m * magnitude / 4).find(s => s * 4 >= value) ?? magnitude * 10 / 4;
    return Math.ceil(value / step) * step;
}

export function initials(name) {
    return String(name ?? '').trim().split(/\s+/).slice(0, 2).map(part => part[0] ?? '').join('').toUpperCase();
}
