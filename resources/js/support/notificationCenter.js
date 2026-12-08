export function previewMail(value, fallback, variables = {}) {
    return String(value ?? '').trim() ? fill(value) : fill(fallback ?? '');
    function fill(text) {
        return String(text).replace(/\{([a-z_]+)\}/g, (match, key) => Object.hasOwn(variables, key) ? String(variables[key]) : match);
    }
}
export function filterDeliveries(rows, channel = '', status = '') {
    return rows.filter(row => (!channel || row.channel === channel) && (!status || row.status === status));
}
