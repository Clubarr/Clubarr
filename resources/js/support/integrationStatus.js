export const groups = [
    { id: 'ok', label: 'Healthy', states: ['ok'] },
    { id: 'fail', label: 'Failed calls', states: ['fail'] },
    { id: 'unknown', label: 'Awaiting observation', states: ['unknown', 'stale'] },
    { id: 'off', label: 'Inactive', states: ['unconfigured', 'disabled'] },
];

export function integrationGroups(rows) {
    return groups.map(group => ({ ...group, count: rows.filter(row => group.states.includes(row.status)).length }));
}

export function matchingIntegrations(rows, filter, search) {
    const query = search.trim().toLowerCase();
    return rows.filter(row =>
        (filter === 'all' || groups.find(group => group.id === filter)?.states.includes(row.status))
        && (!query || [row.name, row.provider, row.endpoint].some(value => String(value ?? '').toLowerCase().includes(query))));
}

export function configuredConnections(rows, showUnused = false) {
    return showUnused ? rows : rows.filter(row => row.status !== 'unconfigured');
}

export function groupedConnections(rows) {
    const groups = new Map();
    for (const row of rows) {
        const id = row.shared_group ?? row.id;
        if (!groups.has(id)) groups.set(id, { id, row, members: [] });
        groups.get(id).members.push(row);
    }
    return [...groups.values()];
}
