<script setup>
import { VueFlow, useVueFlow } from '@vue-flow/core';
import '@vue-flow/core/dist/style.css';
import '@vue-flow/core/dist/theme-default.css';
import { Maximize, Minus, Plus } from 'lucide-vue-next';
import { computed, nextTick, watch } from 'vue';
import { t } from '../../support/i18n.js';
import { entryOf, summary } from '../../support/workflowGraph.js';
import { iconFor } from './nodeKinds.js';
import WorkflowNode from './WorkflowNode.vue';

// The Vue Flow canvas, loaded on its own so the editor library stays out of the main bundle.
// The page owns the graph; this turns it into Vue Flow nodes and reports what the person does.
const props = defineProps({ graph: Object, catalogue: Array, options: Object, errors: Object, selected: String, selectedEdge: String, arrangeRevision: Number });
const emit = defineEmits(['select', 'select-edge', 'move', 'connect', 'remove-nodes', 'remove-edges', 'drop']);
const { screenToFlowCoordinate, zoomIn, zoomOut, fitView } = useVueFlow();
watch(() => props.arrangeRevision, async () => { await nextTick(); fitView({ padding: 0.2, maxZoom: 1 }); });

const nodes = computed(() => props.graph.nodes.map(node => {
    const entry = entryOf(props.catalogue, node.type);
    const errors = props.errors?.[node.id]?.length ?? 0;
    const title = entry ? t(entry.label) : node.type;
    const line = entry ? summary(entry, node.config ?? {}, props.options, t) : '';
    return {
        id: node.id, type: 'wf', position: { ...node.position }, selected: node.id === props.selected,
        ariaLabel: [title, line, entry?.destructive ? t('Destructive') : '', errors ? t('Has problems') : ''].filter(Boolean).join('. '),
        data: { kind: entry?.kind ?? 'action', title, summary: line, destructive: !!entry?.destructive, errors, icon: iconFor(node.type, entry?.kind), terminal: node.type === 'flow.stop' },
    };
}));
const edges = computed(() => props.graph.edges.map(edge => ({
    id: edge.id, source: edge.source, target: edge.target, sourceHandle: edge.branch, type: 'smoothstep', markerEnd: 'arrowclosed',
    label: edge.branch === 'true' ? t('Yes') : edge.branch === 'false' ? t('No') : undefined, selected: edge.id === props.selectedEdge,
    class: edge.branch ? `is-${edge.branch}` : '',
})));

function dropped(event) {
    const type = event.dataTransfer?.getData('application/x-clubarr-node');
    if (!type) return;
    const at = screenToFlowCoordinate({ x: event.clientX, y: event.clientY });
    emit('drop', { type, position: { x: at.x - 110, y: at.y - 24 } });
}
function changed(list) {
    const ids = list.filter(change => change.type === 'remove').map(change => change.id);
    return ids;
}
</script>

<template>
    <div class="wb-canvas" @dragover.prevent @drop.prevent="dropped">
        <VueFlow :nodes="nodes" :edges="edges" :delete-key-code="['Delete', 'Backspace']" :min-zoom="0.3" :max-zoom="1.6" :nodes-connectable="true" fit-view-on-init
            @node-click="({ node }) => emit('select', node.id)" @edge-click="({ edge }) => emit('select-edge', edge.id)" @pane-click="emit('select', null)"
            @node-drag-stop="({ node }) => emit('move', node.id, node.position)"
            @connect="c => emit('connect', { source: c.source, target: c.target, branch: c.sourceHandle ?? null })"
            @nodes-change="list => changed(list).length && emit('remove-nodes', changed(list))" @edges-change="list => changed(list).length && emit('remove-edges', changed(list))">
            <template #node-wf="{ data }"><WorkflowNode :data="data" /></template>
        </VueFlow>
        <div class="wb-zoom" role="group" :aria-label="t('Zoom')">
            <button type="button" class="wb-zoom-btn" :aria-label="t('Zoom in')" @click="zoomIn()"><Plus :size="17" /></button>
            <button type="button" class="wb-zoom-btn" :aria-label="t('Zoom out')" @click="zoomOut()"><Minus :size="17" /></button>
            <button type="button" class="wb-zoom-btn" :aria-label="t('Fit to view')" @click="fitView({ padding: 0.2, maxZoom: 1 })"><Maximize :size="16" /></button>
        </div>
    </div>
</template>

<style>
/* Vue Flow's own colours come from the admin tokens, so light and dark follow the page. */
.cx .wb-canvas .vue-flow { background-color: var(--cx-surface-2); background-image: radial-gradient(var(--cx-line-strong) 1px, transparent 1px); background-size: 22px 22px; }
.cx .wb-canvas .vue-flow__edge-path { stroke: var(--cx-faint); stroke-width: 2; }
.cx .wb-canvas .vue-flow__edge.selected .vue-flow__edge-path, .cx .wb-canvas .vue-flow__edge:focus-visible .vue-flow__edge-path { stroke: var(--cx-accent); stroke-width: 3; }
.cx .wb-canvas .vue-flow__edge.is-true .vue-flow__edge-path { stroke: var(--cx-ok); }
.cx .wb-canvas .vue-flow__edge.is-false .vue-flow__edge-path { stroke: var(--cx-fail); }
.cx .wb-canvas .vue-flow__edge-textbg { fill: var(--cx-surface); }
.cx .wb-canvas .vue-flow__edge-text { fill: var(--cx-text); font-size: 11px; font-weight: 650; }
.cx .wb-canvas .vue-flow__arrowhead polyline { stroke: var(--cx-faint); fill: var(--cx-faint); }
.cx .wb-canvas .vue-flow__connection-path { stroke: var(--cx-accent); }
.cx .wb-canvas .vue-flow__node:focus-visible { outline: 2px solid var(--cx-accent); outline-offset: 3px; border-radius: var(--cx-radius); }
.cx .wb-canvas .vue-flow__selection { background: var(--cx-accent-soft); border-color: var(--cx-accent); }

.wb-canvas { position: relative; min-width: 0; }
.wb-canvas .vue-flow { height: 100%; min-height: 28rem; }
.wb-zoom { position: absolute; left: .75rem; bottom: .75rem; display: grid; border: 1px solid var(--cx-line); border-radius: var(--cx-radius-sm); background: var(--cx-surface); box-shadow: var(--cx-shadow); overflow: hidden; z-index: 5; }
.wb-zoom-btn { display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border: 0; background: transparent; color: var(--cx-text); cursor: pointer; }
.wb-zoom-btn + .wb-zoom-btn { border-top: 1px solid var(--cx-line); }
.wb-zoom-btn:hover { background: var(--cx-surface-2); }

.wb-node { position: relative; width: 14rem; min-height: 3.5rem; padding: .6rem .75rem .65rem; border: 1px solid var(--cx-line-strong); border-left: 4px solid var(--wb-kind, var(--cx-off)); border-radius: var(--cx-radius); background: var(--cx-surface); color: var(--cx-text); box-shadow: var(--cx-shadow); font-family: var(--cx-font); }
.wb-node.is-trigger { --wb-kind: var(--cx-accent); }
.wb-node.is-condition { --wb-kind: var(--cx-info); }
.wb-node.is-action { --wb-kind: var(--cx-ok); }
.wb-node.is-flow { --wb-kind: var(--cx-off); }
.vue-flow__node.selected .wb-node { border-color: var(--cx-accent); outline: 2px solid var(--cx-accent); outline-offset: 1px; }
.wb-node.has-errors { border-color: var(--cx-fail); }
.wb-node-head { display: flex; align-items: center; gap: .4rem; color: var(--wb-kind); }
.wb-node-head strong { overflow-wrap: anywhere; color: var(--cx-text); font-size: .85rem; line-height: 1.25; flex: 1; min-width: 0; }
.wb-node-summary { margin: .3rem 0 0; color: var(--cx-muted); font-size: .76rem; line-height: 1.35; overflow-wrap: anywhere; }
.wb-badge, .wb-destructive { display: inline-flex; align-items: center; gap: .2rem; border-radius: 99px; font-size: .68rem; font-weight: 700; padding: .05rem .4rem; background: var(--cx-fail-soft); color: var(--cx-fail); border: 1px solid color-mix(in srgb, var(--cx-fail) 40%, transparent); }
.wb-destructive { margin-top: .4rem; }
.wb-branches { display: flex; justify-content: space-around; margin: .5rem -.25rem -.2rem; font-size: .68rem; font-weight: 700; color: var(--cx-muted); }
.wb-branches span { width: 50%; text-align: center; }
.wb-handle.vue-flow__handle { width: .7rem; height: .7rem; background: var(--cx-surface); border: 2px solid var(--cx-faint); }
.wb-handle.is-yes.vue-flow__handle { border-color: var(--cx-ok); }
.wb-handle.is-no.vue-flow__handle { border-color: var(--cx-fail); }
.wb-handle.vue-flow__handle:hover, .wb-handle.vue-flow__handle.connectingto { background: var(--cx-accent); border-color: var(--cx-accent); }
</style>
