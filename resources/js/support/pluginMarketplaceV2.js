// Projections of the existing server-validated plugin catalogue.
const termOf = value => String(value ?? '').trim().toLowerCase();
const matches = (values, query) => !query || values.some(value => termOf(value).includes(query));

export function installedCounts(rows = []) {
    return { total: rows.length, enabled: rows.filter(p => p.state === 'enabled').length,
        failed: rows.filter(p => p.state === 'failed').length, updates: rows.filter(p => p.update).length,
        incompatible: rows.filter(p => p.compatible === false).length };
}

export function filterInstalled(rows, query = '', state = '', type = '') {
    const q = termOf(query);
    return (rows ?? []).filter(p => (!state || p.state === state) && (!type || p.type === type) && matches([p.name, p.id, p.version], q));
}

export function filterMarketplace(rows, filters = {}) {
    const q = termOf(filters.query);
    return (rows ?? []).filter(e => (!filters.type || e.type === filters.type) &&
        (!filters.category || (e.categories ?? []).includes(filters.category)) &&
        (!filters.availability || filters.availability === 'compatible' && !!e.latest ||
            filters.availability === 'updates' && !!e.update || filters.availability === 'installed' && !!e.installed ||
            filters.availability === 'available' && !e.installed) &&
        matches([e.name, e.id, e.description, e.author, e.sourceName], q));
}

export const approvalKey = (entry, version) => JSON.stringify([entry.source, entry.id, version?.version ?? null, version?.sha256 ?? null]);

export function settingsPayload(fields, values) {
    return Object.fromEntries(fields.filter(f => Object.hasOwn(values, f.name) && (f.type !== 'secret' || values[f.name] !== '')).map(f => [f.name, values[f.name]]));
}
