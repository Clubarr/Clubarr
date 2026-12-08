import assert from 'node:assert/strict';
import test from 'node:test';
import { addBelow, addNode, connect, defaultsFor, hasTrigger, isShown, MAX_NODES, removeEdge, removeNode, summary, visibleFields } from '../../resources/js/support/workflowGraph.js';

const trigger = { type: 'trigger.schedule', kind: 'trigger', fields: [
    { name: 'every', label: 'Repeat', type: 'select', default: 'daily', options: { minutes: 'Every few minutes', daily: 'Every day', weekly: 'On chosen weekdays' } },
    { name: 'minutes', label: 'Minutes', type: 'number', default: 60, show: { every: 'minutes' } },
    { name: 'time', label: 'Time of day', type: 'time', default: '08:00', show: { every: ['daily', 'weekly'] } },
    { name: 'weekdays', label: 'Weekdays', type: 'weekdays', default: [1], show: { every: 'weekly' } },
] };
const condition = { type: 'condition.group', kind: 'condition', fields: [{ name: 'group', label: 'Group', type: 'group' }] };
const action = { type: 'action.disable', kind: 'action', destructive: true, fields: [
    { name: 'server', label: 'Server', type: 'server' }, { name: 'attempts', label: 'Attempts', type: 'number', default: 3, advanced: true },
    { name: 'all', label: 'All libraries', type: 'boolean', default: true },
] };
const catalogue = [trigger, condition, action];
const empty = { nodes: [], edges: [] };

test('a new node gets the defaults of its fields, a copy each time', () => {
    const { graph, id } = addNode(empty, trigger, { x: 10.4, y: 20.6 }, catalogue);
    assert.equal(id, 'n1');
    assert.deepEqual(graph.nodes[0].config, { every: 'daily', minutes: 60, time: '08:00', weekdays: [1] });
    assert.deepEqual(graph.nodes[0].position, { x: 10, y: 21 });
    assert.notEqual(defaultsFor(trigger).weekdays, trigger.fields[3].default);
});

test('only one trigger, and the node limit holds', () => {
    const one = addNode(empty, trigger, { x: 0, y: 0 }, catalogue).graph;
    assert.ok(hasTrigger(one, catalogue));
    assert.equal(addNode(one, trigger, { x: 0, y: 0 }, catalogue).id, null);
    const full = { nodes: Array.from({ length: MAX_NODES }, (_, i) => ({ id: `n${i + 1}`, type: action.type, config: {}, position: { x: 0, y: 0 } })), edges: [] };
    assert.equal(addNode(full, action, { x: 0, y: 0 }, catalogue).id, null);
});

test('connect gives condition edges a branch and others null', () => {
    let g = addNode(empty, trigger, { x: 0, y: 0 }, catalogue).graph;
    g = addNode(g, condition, { x: 0, y: 100 }, catalogue).graph;
    g = addNode(g, action, { x: 0, y: 200 }, catalogue).graph;
    g = connect(g, 'n1', 'n2', 'false', catalogue);
    g = connect(g, 'n2', 'n3', 'false', catalogue);
    assert.deepEqual(g.edges.map(e => e.branch), [null, 'false']);
    assert.equal(connect(g, 'n2', 'n3', 'false', catalogue), g, 'a duplicate changes nothing');
    assert.equal(connect(g, 'n3', 'n1', null, catalogue), g, 'nothing goes into the trigger');
    assert.equal(connect(g, 'n3', 'n3', null, catalogue), g, 'no self loop');
});

test('removing a node removes its edges; removeEdge removes one', () => {
    let g = addNode(empty, trigger, { x: 0, y: 0 }, catalogue).graph;
    g = addBelow(g, action, 'n1', catalogue).graph;
    g = addBelow(g, action, 'n2', catalogue).graph;
    assert.equal(g.edges.length, 2);
    assert.equal(removeEdge(g, g.edges[0].id).edges.length, 1);
    const smaller = removeNode(g, 'n2');
    assert.deepEqual(smaller.nodes.map(n => n.id), ['n1', 'n3']);
    assert.equal(smaller.edges.length, 0);
});

test('adding below a condition uses the free branch first', () => {
    let g = addNode(empty, condition, { x: 0, y: 0 }, catalogue).graph;
    g = addBelow(g, action, 'n1', catalogue).graph;
    g = addBelow(g, action, 'n1', catalogue).graph;
    assert.deepEqual(g.edges.map(e => e.branch), ['true', 'false']);
});

test('show rules read the config with defaults, and advanced fields are split off', () => {
    const shown = config => visibleFields(trigger, config).main.map(f => f.name);
    assert.deepEqual(shown({}), ['every', 'time']);
    assert.deepEqual(shown({ every: 'minutes' }), ['every', 'minutes']);
    assert.deepEqual(shown({ every: 'weekly' }), ['every', 'time', 'weekdays']);
    assert.equal(isShown(trigger.fields[1], { every: 'daily' }, trigger), false);
    const parts = visibleFields(action, {});
    assert.deepEqual([parts.main.map(f => f.name), parts.advanced.map(f => f.name)], [['server', 'all'], ['attempts']]);
});

test('summary is one short line from the main fields', () => {
    const options = { servers: [{ id: 2, name: 'Home Plex' }] };
    assert.equal(summary(trigger, { every: 'weekly', time: '07:30', weekdays: [1, 5] }, {}), 'Every day'.replace('Every day', 'On chosen weekdays') + ' · Time of day: 07:30 · Weekdays: Mon, Fri');
    assert.equal(summary(action, { server: 2, all: true }, options), 'Server: Home Plex · All libraries');
    assert.equal(summary(action, {}, options), '');
    assert.equal(summary(action, { server: 2 }, options, text => text.toUpperCase()), 'SERVER: Home Plex');
    assert.ok(summary({ fields: [{ name: 'x', label: 'X', type: 'text' }] }, { x: 'a'.repeat(200) }).length <= 90);
});

test('tidy layout keeps configuration and connections intact, separates branches and is deterministic', async () => {
    const { tidyGraph } = await import('../../resources/js/support/workflowEditor.js');
    let g = addNode(empty, trigger, { x: 10, y: 20 }, catalogue).graph;
    g = addBelow(g, condition, 'n1', catalogue).graph;
    g = addBelow(g, action, 'n2', catalogue).graph;
    g = addBelow(g, action, 'n2', catalogue).graph;
    const before = JSON.stringify(g);
    const tidy = tidyGraph(g, catalogue);
    assert.deepEqual(tidy.edges, g.edges);
    assert.deepEqual(tidy.nodes.map(n => [n.id, n.config]), g.nodes.map(n => [n.id, n.config]));
    assert.equal(tidy.nodes[2].position.y, tidy.nodes[3].position.y);
    assert.notEqual(tidy.nodes[2].position.x, tidy.nodes[3].position.x);
    assert.ok(tidy.nodes[1].position.y > tidy.nodes[0].position.y);
    assert.deepEqual(tidyGraph(tidy, catalogue), tidy);
    assert.equal(JSON.stringify(g), before);
});
test('tidy layout handles cycles and disconnected nodes without changing the graph topology', async () => {
    const { tidyGraph } = await import('../../resources/js/support/workflowEditor.js');
    const g = { nodes: ['a','b','c'].map(id => ({ id, type: action.type, config: {}, position: { x: 0, y: 0 } })), edges: [{ id: 'ab', source: 'a', target: 'b' }, { id: 'ba', source: 'b', target: 'a' }] };
    const tidy = tidyGraph(g, catalogue);
    assert.equal(new Set(tidy.nodes.map(n => JSON.stringify(n.position))).size, 3);
    assert.deepEqual(tidy.edges, g.edges);
});
test('undo history is bounded, supports redo and drops redo after a new edit', async () => {
    const { editorHistory } = await import('../../resources/js/support/workflowEditor.js');
    const h = editorHistory(2);
    h.record(empty);
    const first = addNode(empty, trigger, { x: 0, y: 0 }, catalogue).graph;
    h.record(first);
    const second = addBelow(first, action, 'n1', catalogue).graph;
    h.record(second);
    const third = addBelow(second, action, 'n2', catalogue).graph;
    assert.deepEqual(h.undo(third), second);
    assert.deepEqual(h.undo(second), first);
    assert.equal(h.undo(first), null);
    assert.deepEqual(h.redo(first), second);
    h.record(second);
    assert.equal(h.redo(third), null);
    h.clear();
    assert.equal(h.undo(third), null);
});
