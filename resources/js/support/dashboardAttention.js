const levels = ['critical', 'warning', 'task', 'info', 'other'];
const levelOf = row => levels.includes(row.level) ? row.level : 'other';

export function attentionSummary(rows) {
    const counts = { total: 0, actionable: 0, critical: 0, warning: 0, task: 0, info: 0, other: 0 };
    for (const row of Array.isArray(rows) ? rows : []) {
        const level = levelOf(row);
        counts[level]++;
        counts.total++;
        if (['critical', 'warning', 'task'].includes(level)) counts.actionable++;
    }
    return counts;
}

export function filterAttention(rows, level = 'all', search = '') {
    const query = search.trim().toLowerCase();
    return (Array.isArray(rows) ? rows : []).filter(row =>
        (level === 'all' || levelOf(row) === level)
        && (!query || [row.title, row.detail, row.action].some(value => String(value ?? '').toLowerCase().includes(query)))
    ).sort((a, b) => levels.indexOf(levelOf(a)) - levels.indexOf(levelOf(b)));
}

// Only ordinary navigation. Relative links must be root-relative; external
// links must use HTTPS. No credentials, control characters or backslashes.
export function attentionLink(url, base = null) {
    if (typeof url !== 'string' || !url || url !== url.trim() || /[\\\u0000-\u0020\u007f]/.test(url)) return null;
    if (url.startsWith('/') && !url.startsWith('//')) return { href: url, external: false };
    try {
        const parsed = new URL(url);
        if (!['http:', 'https:'].includes(parsed.protocol) || parsed.username || parsed.password) return null;
        const internal = base !== null && parsed.origin === new URL(base).origin;
        if (!internal && parsed.protocol !== 'https:') return null;
        return { href: url, external: !internal };
    } catch { return null; }
}
