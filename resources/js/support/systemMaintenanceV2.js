const termOf = value => String(value ?? '').trim().toLowerCase();
export function healthCounts(components = {}) {
    const counts = { ok: 0, warn: 0, fail: 0, off: 0, unknown: 0 };
    for (const component of Object.values(components)) {
        const status = component?.status;
        counts[Object.hasOwn(counts, status) ? status : 'unknown']++;
    }
    return counts;
}
export function filterHealth(rows, query = '', status = '') {
    const q = termOf(query);
    return (rows ?? []).filter(row => (!status || row.status === status) && (!q || [row.name, row.type].some(v => termOf(v).includes(q))));
}
export function filterJobs(rows, query = '', state = '') {
    const q = termOf(query);
    return (rows ?? []).filter(row => (!state || row.state === state) && (!q || termOf(row.name).includes(q)));
}
export function backupMatches(rows, query = '', kind = '') {
    const q = termOf(query);
    return (rows ?? []).filter(row => (!kind || row.kind === kind) && (!q || termOf(row.name).includes(q)));
}
// Export only known, non-identifying health facts; no arbitrary server data or exception strings.
export function diagnosticSummary(snapshot) {
    const result = { schema: snapshot.schema, checked_at: snapshot.checked_at, status: snapshot.status, version: snapshot.version, components: {} };
    const fields = { database: ['driver', 'latency_ms', 'migrations_pending', 'size_bytes', 'wal_bytes'], queue: ['oldest_waiting_seconds', 'failed_last_24h', 'failed_total'], scheduler: ['age_seconds'], media_servers: [], integrations: [], backups: ['count', 'age_hours', 'total_bytes'], disk: ['free_bytes', 'total_bytes', 'used_percent'] };
    for (const [name, keys] of Object.entries(fields)) {
        const component = snapshot.components?.[name];
        if (!component) continue;
        const row = { status: ['ok', 'warn', 'fail', 'off'].includes(component.status) ? component.status : 'unknown' };
        for (const key of keys) {
            const value = component[key];
            if (value === null || typeof value === 'number' && Number.isFinite(value) || key === 'driver' && ['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'].includes(value)) row[key] = value;
        }
        result.components[name] = row;
    }
    return result;
}
export function previewGuard() {
    let generation = 0;
    return { begin: () => ++generation, invalidate: () => { generation++; }, current: token => token === generation };
}
