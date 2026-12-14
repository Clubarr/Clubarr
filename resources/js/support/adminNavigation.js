function pathOf(url) {
    try {
        return new URL(url, 'http://clubarr.invalid').pathname.replace(/\/$/, '') || '/';
    } catch {
        return '';
    }
}

export function activeAdminPage(pages, current, url) {
    const path = pathOf(url);
    const match = pages.map(page => ({ page, path: pathOf(page.url) })).filter(p =>
        p.path && (path === p.path || (p.page.key !== 'overview' && path.startsWith(p.path + '/'))))
        .sort((a, b) => b.path.length - a.path.length)[0];
    if (match) return match.page.key;
    if (pages.some(page => page.key === current)) return current;
    const aliases = { 'admin-extensions': 'admin-tickets', 'admin-wishes': 'admin-tickets', 'club-moderation': 'admin-tickets',
        'admin-waitlist': 'admin-applications', 'member-groups': 'members', 'analytics-members': 'analytics',
        'analytics-requests': 'analytics', 'analytics-automation': 'analytics', checks: 'system' };
    return pages.some(page => page.key === aliases[current]) ? aliases[current] : 'management';
}

export function favoritePages(pages, ids) {
    const allowed = new Map(pages.filter(p => !p.key.startsWith('plugin:')).map(p => [p.key, p]));
    return [...new Set(ids)].filter(id => allowed.has(id)).map(id => allowed.get(id));
}

export function searchAdminPages(pages, query) {
    const q = query.trim().toLowerCase();
    if (!q) return pages;
    const terms = q.split(/\s+/);
    return pages.filter(page => terms.every(term => (page.label + ' ' + (page.group ?? '') + ' ' + page.key).toLowerCase().includes(term)))
        .sort((a, b) => Number(b.label.toLowerCase() === q) - Number(a.label.toLowerCase() === q)
            || Number(b.label.toLowerCase().startsWith(q)) - Number(a.label.toLowerCase().startsWith(q)));
}

// One expanded group; active nested routes take precedence over stored preferences.
export function openAdminGroup(groups, active, closed = []) {
    const named = groups.filter(group => group.group);
    return named.find(group => group.items.some(item => item.key === active))?.id ?? named.find(group => !closed.includes(group.id))?.id ?? null;
}

// Website pages share local tabs. Keep the canonical inventory for search,
// favorites, permission checks and deep links; collapse only the sidebar rows.
export function sidebarItems(group) {
    if (group.id !== 'website') return group.items;
    const keys = ['look', 'front-page', 'site-pages', 'pictures'];
    const pages = keys.map(key => group.items.find(item => item.key === key)).filter(Boolean);
    if (!pages.length) return group.items;
    return group.items.flatMap(item => !keys.includes(item.key) ? [item] : item.key === pages[0].key
        ? [{ ...item, label: 'Website & appearance', activeKeys: pages.map(page => page.key) }] : []);
}
