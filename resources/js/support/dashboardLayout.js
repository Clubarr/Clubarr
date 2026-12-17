import { defaults } from '../../theme/geometry.js';

// Only registered widgets can participate in the dashboard layout.
// Permission filtering affects presentation, never server authorization.
export const dashboardWidgets = Object.freeze([
    { id: 'metrics', label: 'Key figures', size: defaults.widgetSize, fields: ['memberships', 'admissions', 'requests', 'backups'] },
    { id: 'operations', label: 'Attention & system', size: defaults.widgetSize, fields: [] },
    { id: 'trends', label: 'Growth & trends', size: defaults.widgetSize, fields: ['growth', 'requests', 'jobs'] },
    { id: 'plugins', label: 'From plugins', size: defaults.widgetSize, fields: ['pluginWidgets'] },
    { id: 'media', label: 'Servers & streaming', size: defaults.widgetSize, fields: ['servers', 'liveDataUrl'] },
    { id: 'members', label: 'Upcoming & recent activity', size: defaults.widgetSize, fields: ['memberships', 'activity'] },
]);
const byId = new Map(dashboardWidgets.map(widget => [widget.id, widget]));
const sizes = new Set(['half', 'wide']);

export function normalizeLayout(layout) {
    const seen = new Set();
    const result = [];
    for (const item of Array.isArray(layout) ? layout : []) {
        const widget = byId.get(item?.id);
        if (!widget || seen.has(widget.id)) continue;
        seen.add(widget.id);
        result.push({ id: widget.id, size: sizes.has(item.size) ? item.size : widget.size, hidden: widget.id !== 'operations' && item.hidden === true });
    }
    for (const widget of dashboardWidgets) {
        if (!seen.has(widget.id)) result.push({ id: widget.id, size: widget.size, hidden: false });
    }
    return result;
}

export function visibleWidgets(layout, data, includeHidden = false) {
    return normalizeLayout(layout).filter(item => {
        const fields = byId.get(item.id).fields;
        return (includeHidden || !item.hidden) && (fields.length === 0 || fields.some(field => data[field] !== null));
    });
}

export function moveWidget(layout, id, direction, eligibleIds = null) {
    const next = normalizeLayout(layout);
    if (![-1, 1].includes(direction)) return next;
    const eligible = eligibleIds ? next.filter(item => eligibleIds.includes(item.id)) : next;
    const index = eligible.findIndex(item => item.id === id);
    if (index < 0 || !eligible[index + direction]) return next;
    const first = next.findIndex(item => item.id === id);
    const second = next.findIndex(item => item.id === eligible[index + direction].id);
    [next[first], next[second]] = [next[second], next[first]];
    return next;
}

export function resizeWidget(layout, id, size) {
    return normalizeLayout(layout).map(item => item.id === id && sizes.has(size) ? { ...item, size } : item);
}

export function setWidgetHidden(layout, id, hidden) {
    return normalizeLayout(layout).map(item => item.id === id && id !== 'operations' ? { ...item, hidden: hidden === true } : item);
}

export function dashboardShortcuts(actions, primaryUrl) {
    return (actions ?? []).filter(action => !primaryUrl || action.url !== primaryUrl);
}
