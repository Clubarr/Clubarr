// Presentation filters are independent of the paginated execution history.
export function filterWorkflows(rows, state = 'all', search = '') {
    const query = search.trim().toLowerCase();
    return rows.filter(row => {
        if (state === 'active' && !row.enabled) return false;
        if (state === 'inactive' && row.enabled) return false;
        if (state === 'failed' && !row.failed) return false;
        return !query || [row.name, row.description, row.trigger].some(value => String(value ?? '').toLowerCase().includes(query));
    });
}
