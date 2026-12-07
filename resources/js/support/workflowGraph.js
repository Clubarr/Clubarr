// Pure helpers for the workflow builder: they take a graph ({nodes, edges}) and
// return a new one, so the page can diff, undo and test them without a canvas.
export const MAX_NODES = 60;
export const KINDS = ['trigger', 'condition', 'action', 'flow'];

export const entryOf = (catalogue, type) => catalogue.find(entry => entry.type === type);
export const hasTrigger = (graph, catalogue) => graph.nodes.some(node => entryOf(catalogue, node.type)?.kind === 'trigger');

/** The config a node starts with: every field's default. */
export function defaultsFor(entry) {
    const config = {};
    for (const field of entry.fields ?? []) {
        if (field.default !== undefined) config[field.name] = structuredClone(field.default);
    }
    return config;
}

function nextId(graph) {
    let n = graph.nodes.length + 1;
    while (graph.nodes.some(node => node.id === `n${n}`)) n++;
    return `n${n}`;
}

/** Adds a node of this catalogue entry with default config. Returns { graph, id } (id is null at the limit or for a second trigger). */
export function addNode(graph, entry, position, catalogue = [entry]) {
    if (graph.nodes.length >= MAX_NODES || (entry.kind === 'trigger' && hasTrigger(graph, catalogue))) return { graph, id: null };
    const id = nextId(graph);
    const node = { id, type: entry.type, config: defaultsFor(entry), position: { x: Math.round(position.x), y: Math.round(position.y) } };
    return { graph: { ...graph, nodes: [...graph.nodes, node] }, id };
}

/** Connects source to target. Edges out of a condition carry 'true' or 'false', all others null. Returns the same graph when the edge is not allowed. */
export function connect(graph, source, target, branch, catalogue) {
    const from = graph.nodes.find(node => node.id === source);
    const to = graph.nodes.find(node => node.id === target);
    if (!from || !to || source === target || entryOf(catalogue, to.type)?.kind === 'trigger') return graph;
    const isCondition = entryOf(catalogue, from.type)?.kind === 'condition';
    const wanted = isCondition ? (branch === 'false' ? 'false' : 'true') : null;
    if (graph.edges.some(edge => edge.source === source && edge.target === target && edge.branch === wanted)) return graph;
    return { ...graph, edges: [...graph.edges, { id: `e${source}-${wanted ?? 'next'}-${target}`, source, target, branch: wanted }] };
}

export const removeEdge = (graph, id) => ({ ...graph, edges: graph.edges.filter(edge => edge.id !== id) });

export const removeNode = (graph, id) => ({
    ...graph,
    nodes: graph.nodes.filter(node => node.id !== id),
    edges: graph.edges.filter(edge => edge.source !== id && edge.target !== id),
});

export const moveNode = (graph, id, position) => ({
    ...graph,
    nodes: graph.nodes.map(node => node.id === id ? { ...node, position: { x: Math.round(position.x), y: Math.round(position.y) } } : node),
});

export const setConfig = (graph, id, name, value) => ({
    ...graph,
    nodes: graph.nodes.map(node => node.id === id ? { ...node, config: { ...node.config, [name]: value } } : node),
});

/** Adds a node under another one and connects them (a condition's free branch first). */
export function addBelow(graph, entry, afterId, catalogue) {
    const after = graph.nodes.find(node => node.id === afterId);
    if (!after) return addNode(graph, entry, { x: 80, y: 80 }, catalogue);
    const out = graph.edges.filter(edge => edge.source === afterId);
    const afterEntry = entryOf(catalogue, after.type);
    const branch = afterEntry?.kind === 'condition' ? (out.some(edge => edge.branch === 'true') ? 'false' : 'true') : null;
    const sideways = branch === 'false' ? 240 : 0;
    const added = addNode(graph, entry, { x: after.position.x + sideways, y: after.position.y + 170 }, catalogue);
    if (!added.id || entry.kind === 'trigger') return added;
    return { graph: connect(added.graph, afterId, added.id, branch, catalogue), id: added.id };
}

/** A field is shown when every `show` condition holds (value or list of values), judged on the config with defaults. */
export function isShown(field, config, entry) {
    return Object.entries(field.show ?? {}).every(([name, wanted]) => {
        const own = entry?.fields?.find(f => f.name === name);
        const value = config[name] ?? own?.default;
        return Array.isArray(wanted) ? wanted.includes(value) : value === wanted;
    });
}

/** The fields to show for a config, split into the main ones and the collapsed "More" ones. */
export function visibleFields(entry, config) {
    const shown = (entry.fields ?? []).filter(field => isShown(field, config, entry));
    return { main: shown.filter(field => !field.advanced), advanced: shown.filter(field => field.advanced) };
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** One line about a node's config, e.g. "Server: Plex · Days: 30". `t` translates, `options` is the page's options prop. */
export function summary(entry, config, options = {}, t = text => text) {
    if (!entry) return '';
    const parts = [];
    for (const field of visibleFields(entry, config).main) {
        const value = config[field.name];
        let text = null;
        if (field.type === 'boolean') text = value ? t(field.label) : null;
        else if (value === undefined || value === null || value === '' || (Array.isArray(value) && !value.length)) continue;
        else if (field.type === 'select' || field.type === 'event') text = t(field.options?.[value] ?? String(value));
        else if (field.type === 'server') text = options.servers?.find(s => s.id === value)?.name ?? '#' + value;
        else if (field.type === 'group') text = options.groups?.find(g => g.id === value)?.name ?? '#' + value;
        else if (field.type === 'template') text = options.templates?.find(x => x.id === value)?.name ?? '#' + value;
        else if (field.type === 'weekdays') text = value.map(day => t(WEEKDAYS[day] ?? String(day))).join(', ');
        else if (field.type === 'libraries') text = String(value.length);
        else text = String(value);
        if (text === null) continue;
        parts.push(field.type === 'boolean' || field.type === 'event' || field.type === 'select' ? text : `${t(field.label)}: ${text}`);
    }
    const line = parts.join(' · ');
    return line.length > 90 ? `${line.slice(0, 89)}…` : line;
}

export const hasDestructive = (graph, catalogue) => graph.nodes.some(node => entryOf(catalogue, node.type)?.destructive);
