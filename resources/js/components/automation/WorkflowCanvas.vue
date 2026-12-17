<script setup>
import { workflow } from '../../../theme/geometry.js';
import { VueFlow, useVueFlow } from '@vue-flow/core';
import { Maximize, Minus, Plus } from '../../../theme/icons.js';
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
watch(() => props.arrangeRevision, async () => { await nextTick(); fitView(workflow.fit); });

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
    id: edge.id, source: edge.source, target: edge.target, sourceHandle: edge.branch, ...workflow.edge,
    label: edge.branch === 'true' ? t('Yes') : edge.branch === 'false' ? t('No') : undefined, selected: edge.id === props.selectedEdge,
    class: edge.branch ? `is-${edge.branch}` : '',
})));

function dropped(event) {
    const type = event.dataTransfer?.getData('application/x-clubarr-node');
    if (!type) return;
    const at = screenToFlowCoordinate({ x: event.clientX, y: event.clientY });
    emit('drop', { type, position: workflow.center(at) });
}
function changed(list) {
    const ids = list.filter(change => change.type === 'remove').map(change => change.id);
    return ids;
}
</script>

<template>
    <div class="wb-canvas" @dragover.prevent @drop.prevent="dropped">
        <VueFlow :nodes="nodes" :edges="edges" :delete-key-code="['Delete', 'Backspace']" v-bind="workflow.zoom" :nodes-connectable="true" fit-view-on-init
            @node-click="({ node }) => emit('select', node.id)" @edge-click="({ edge }) => emit('select-edge', edge.id)" @pane-click="emit('select', null)"
            @node-drag-stop="({ node }) => emit('move', node.id, node.position)"
            @connect="c => emit('connect', { source: c.source, target: c.target, branch: c.sourceHandle ?? null })"
            @nodes-change="list => changed(list).length && emit('remove-nodes', changed(list))" @edges-change="list => changed(list).length && emit('remove-edges', changed(list))">
            <template #node-wf="{ data }"><WorkflowNode :data="data" /></template>
        </VueFlow>
        <div class="wb-zoom" role="group" :aria-label="t('Zoom')">
            <button type="button" class="wb-zoom-btn" :aria-label="t('Zoom in')" @click="zoomIn()"><Plus data-icon-role="feedback" /></button>
            <button type="button" class="wb-zoom-btn" :aria-label="t('Zoom out')" @click="zoomOut()"><Minus data-icon-role="feedback" /></button>
            <button type="button" class="wb-zoom-btn" :aria-label="t('Fit to view')" @click="fitView(workflow.fit)"><Maximize data-icon-role="action" /></button>
        </div>
    </div>
</template>

<style src="../../../theme/components/automation/WorkflowCanvas.css"></style>
