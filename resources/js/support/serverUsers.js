export function matchingRemoteUsers(rows, search = '') {
    const query = search.trim().toLowerCase();
    return rows.filter(row => [row.name, row.email].some(value => String(value ?? '').toLowerCase().includes(query)));
}

export function toggleRemoteUser(selected, id) {
    if (selected.includes(id)) return selected.filter(value => value !== id);
    return selected.length < 100 ? [...selected, id] : selected;
}

export function importableSelection(selected, rows) {
    const available = new Set(rows.map(row => row.id));
    return [...new Set(selected)].filter(id => available.has(id)).slice(0, 100);
}
