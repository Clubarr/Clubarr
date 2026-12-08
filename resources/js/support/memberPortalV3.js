const termOf = value => String(value ?? '').trim().toLowerCase();
export function accountOverview(accounts = []) {
    return { total: accounts.length, watchable: accounts.filter(a => a.status === 'active' && !!a.watch).length, pending: accounts.filter(a => a.status === 'pending').length };
}
export function filterAccounts(accounts, query = '', status = '') {
    const q = termOf(query);
    return (accounts ?? []).filter(a => (!status || a.status === status) && (!q || [a.name, a.type, a.kind].some(v => termOf(v).includes(q))));
}
export function filterTitles(rows, query = '') {
    const q = termOf(query);
    return (rows ?? []).filter(row => !q || [row.title, row.name, row.episode].some(v => termOf(v).includes(q)));
}
// Presentation preferences, never authorization decisions.
export const portalVisible = (portal, key) => portal?.[key] !== false;
