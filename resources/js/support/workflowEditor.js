import { workflow } from '../../theme/geometry.js';

// Client-only editor utilities. Never change the graph's execution semantics.
const copy = value => JSON.parse(JSON.stringify(value));

export function editorHistory(limit = 30) {
    const past = [], future = [];
    return {
        get canUndo() { return past.length > 0; },
        get canRedo() { return future.length > 0; },
        record(graph) {
            past.push(copy(graph));
            if (past.length > limit) past.shift();
            future.length = 0;
        },
        undo(graph) {
            if (!past.length) return null;
            future.push(copy(graph));
            return past.pop();
        },
        redo(graph) {
            if (!future.length) return null;
            past.push(copy(graph));
            return future.pop();
        },
        clear() { past.length = future.length = 0; },
    };
}

/** Arrange a DAG into levels; disconnected and cyclic drafts remain editable.
 *  Preserve IDs, config, ordering and edges, changing only node positions.
 */
export function tidyGraph(graph, catalogue = []) {
    const ids = new Set(graph.nodes.map(node => node.id));
    const incoming = new Map([...ids].map(id => [id, 0]));
    const outgoing = new Map([...ids].map(id => [id, []]));
    for (const edge of graph.edges) {
        if (!ids.has(edge.source) || !ids.has(edge.target)) continue;
        incoming.set(edge.target, incoming.get(edge.target) + 1);
        outgoing.get(edge.source).push(edge.target);
    }
    const kind = node => catalogue.find(entry => entry.type === node.type)?.kind;
    const queue = graph.nodes.filter(node => incoming.get(node.id) === 0)
        .sort((a, b) => Number(kind(b) === 'trigger') - Number(kind(a) === 'trigger')).map(node => node.id);
    const depth = new Map(queue.map(id => [id, 0]));
    const placed = new Set();
    for (let i = 0; i < queue.length; i++) {
        const id = queue[i];
        placed.add(id);
        for (const target of outgoing.get(id)) {
            depth.set(target, Math.max(depth.get(target) ?? 0, depth.get(id) + 1));
            incoming.set(target, incoming.get(target) - 1);
            if (incoming.get(target) === 0) queue.push(target);
        }
    }
    const rows = new Map();
    for (const id of queue) {
        const level = depth.get(id);
        if (!rows.has(level)) rows.set(level, []);
        rows.get(level).push(id);
    }
    const remaining = graph.nodes.filter(node => !placed.has(node.id));
    const tail = Math.max(-1, ...rows.keys()) + 1;
    remaining.forEach((node, i) => {
        const level = tail + Math.floor(i / 4);
        if (!rows.has(level)) rows.set(level, []);
        rows.get(level).push(node.id);
    });
    const positions = new Map();
    for (const [level, row] of rows) {
        row.forEach((id, i) => positions.set(id, workflow.position(i, level)));
    }
    return { ...graph, nodes: graph.nodes.map(node => ({ ...node, position: positions.get(node.id) })) };
}
