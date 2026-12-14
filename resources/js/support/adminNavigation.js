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

// Collapse only families with shared local navigation. The canonical inventory
// remains intact for permission checks, favorites, search and deep links.
const sidebarFamilies = {
    website: { label: 'Website & appearance', keys: ['look', 'front-page', 'site-pages', 'pictures'] },
    people: [
        { label: 'Support', keys: ['admin-tickets', 'admin-extensions', 'admin-wishes'] },
        { label: 'Admissions', keys: ['admin-applications', 'admin-waitlist'] },
        { label: 'Onboarding', keys: ['member-groups', 'wizard', 'wizard-bundles'] },
    ],
    community: { label: 'Community management', keys: ['club-moderation', 'movie-nights', 'challenges'] },
    requests: { label: 'Request center', keys: ['request-queue', 'request-settings', 'analytics-requests'] },
    insights: { label: 'Analytics & statistics', keys: ['analytics', 'admin-statistics', 'analytics-live', 'analytics-members', 'analytics-servers', 'analytics-automation', 'alert-center', 'reports'] },
    mail: { label: 'Mail administration', keys: ['mail', 'mail-texts', 'newsletters', 'mail-log'] },
    security: { label: 'Security center', keys: ['security', 'policies'] },
};

export function sidebarItems(group) {
    const configured = sidebarFamilies[group.id];
    if (!configured) return group.items;
    const families = Array.isArray(configured) ? configured : [configured];
    return families.reduce((items, family) => collapseFamily(items, family), group.items);
}

function collapseFamily(items, family) {
    const pages = family.keys.map(key => items.find(item => item.key === key)).filter(Boolean);
    if (!pages.length) return items;
    const first = items.find(item => family.keys.includes(item.key));
    return items.flatMap(item => !family.keys.includes(item.key) ? [item] : item.key === first.key
        ? [{ ...pages[0], label: family.label, activeKeys: pages.map(page => page.key), badgeKeys: [...new Set(pages.map(page => page.badge ?? page.key))] }] : []);
}

export function sidebarBadge(item, badges) {
    return (item.badgeKeys ?? [item.badge ?? item.key]).reduce((total, key) => total + Math.max(0, Number(badges[key]) || 0), 0);
}
