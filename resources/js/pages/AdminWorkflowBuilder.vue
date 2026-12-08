<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Download, FlaskConical, History, ListChecks, Mouse, PanelLeft, PanelRight, Power, Redo2, RotateCcw, Save, Undo2, Trash2, TriangleAlert, Upload, Workflow } from 'lucide-vue-next';
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import NodeConfigPanel from '../components/automation/NodeConfigPanel.vue';
import NodePalette from '../components/automation/NodePalette.vue';
import TestDialog from '../components/automation/TestDialog.vue';
import { dateTime, relative } from '../support/format.js';
import { triggerLabel } from '../support/automation.js';
import { t, tc } from '../support/i18n.js';
import { editorHistory, tidyGraph } from '../support/workflowEditor.js';
import { addBelow, addNode, connect, entryOf, hasDestructive, hasTrigger, MAX_NODES, moveNode, removeEdge, removeNode, setConfig } from '../support/workflowGraph.js';

// Vue Flow is heavy and only this page needs it, so it loads as its own chunk.
const WorkflowCanvas = defineAsyncComponent(() => import('../components/automation/WorkflowCanvas.vue'));

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, workflow: Object, versions: Array, catalogue: Array, options: Object, recent: Array });
const page = usePage();

const clone = value => JSON.parse(JSON.stringify(value));
const graph = ref(clone(props.workflow.graph));
const name = ref(props.workflow.name);
const description = ref(props.workflow.description ?? '');
const note = ref('');
const errors = ref(clone(props.workflow.errors ?? {}));
const selected = ref(null);
const selectedEdge = ref(null);
const snapshot = () => JSON.stringify({ name: name.value, description: description.value, graph: graph.value });
const saved = ref(snapshot());
const dirty = computed(() => snapshot() !== saved.value);
const history = editorHistory(30);
const canUndo = ref(false);
const canRedo = ref(false);
const arrangeRevision = ref(0);
let applyingHistory = false;
function updateHistoryButtons() {
    canUndo.value = history.canUndo;
    canRedo.value = history.canRedo;
}
watch(graph, (next, previous) => {
    if (!applyingHistory && JSON.stringify(next) !== JSON.stringify(previous)) {
        history.record(previous);
        updateHistoryButtons();
    }
}, { flush: 'sync' });
function replaceGraph(next) {
    applyingHistory = true;
    try { graph.value = next; } finally { applyingHistory = false; }
    if (!graph.value.nodes.some(n => n.id === selected.value)) selected.value = null;
    if (!graph.value.edges.some(e => e.id === selectedEdge.value)) selectedEdge.value = null;
    updateHistoryButtons();
}
function undo() {
    const next = history.undo(graph.value);
    if (next) replaceGraph(next);
}
function redo() {
    const next = history.redo(graph.value);
    if (next) replaceGraph(next);
}
function arrange() {
    graph.value = tidyGraph(graph.value, props.catalogue);
    arrangeRevision.value++;
}

// The server's graph replaces ours when it changes (a restore, a save), not when only the on/off state does.
watch(() => props.workflow.version + JSON.stringify(props.workflow.graph), () => {
    history.clear();
    replaceGraph(clone(props.workflow.graph));
    name.value = props.workflow.name;
    description.value = props.workflow.description ?? '';
    errors.value = clone(props.workflow.errors ?? {});
    if (!graph.value.nodes.some(n => n.id === selected.value)) selected.value = null;
    saved.value = snapshot();
});

const node = computed(() => graph.value.nodes.find(n => n.id === selected.value) ?? null);
const triggerTaken = computed(() => hasTrigger(graph.value, props.catalogue));
const full = computed(() => graph.value.nodes.length >= MAX_NODES);
const titleOf = n => { const e = entryOf(props.catalogue, n.type); return `${graph.value.nodes.indexOf(n) + 1}. ${e ? t(e.label) : n.type}`; };

// Validation on the server, a moment after the last change.
const checking = ref(false);
const validationUnavailable = ref(false);
let timer;
let pending;
let validationRevision = 0;
watch(graph, () => {
    clearTimeout(timer);
    pending?.abort();
    pending = null;
    const revision = ++validationRevision;
    checking.value = true;
    validationUnavailable.value = false;
    timer = setTimeout(async () => {
        const request = pending = new AbortController();
        const timeout = setTimeout(() => request.abort(), 15000);
        try {
            const response = await fetch(props.urls.validate, {
                method: 'POST', signal: request.signal, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
                body: JSON.stringify({ graph: graph.value }),
            });
            if (!response.ok || response.redirected) throw new Error('Validation unavailable');
            const result = await response.json();
            if (!result.errors || typeof result.errors !== 'object') throw new Error('Invalid validation response');
            if (revision !== validationRevision) return;
            if (request.signal.aborted) throw new Error('Validation timed out');
            errors.value = result.errors;
        } catch {
            if (revision === validationRevision) validationUnavailable.value = true;
        } finally {
            clearTimeout(timeout);
            if (revision === validationRevision) checking.value = false;
        }
    }, 500);
}, { deep: true, flush: 'sync' });
onBeforeUnmount(() => { validationRevision++; clearTimeout(timer); pending?.abort(); });

const problems = computed(() => Object.entries(errors.value).flatMap(([id, list]) => (list ?? []).map(message => ({ id, message }))));
const nodeErrors = id => errors.value[id] ?? [];

// Edits
const narrow = ref(false);
const drawer = ref(null); // 'palette' | 'config' | null, on narrow screens
function pick(id) {
    selected.value = id;
    selectedEdge.value = null;
    if (id && narrow.value) drawer.value = 'config';
}
function add(entry, position) {
    const result = position ? addNode(graph.value, entry, position, props.catalogue)
        : selected.value ? addBelow(graph.value, entry, selected.value, props.catalogue)
            : addNode(graph.value, entry, { x: 80, y: Math.max(-90, ...graph.value.nodes.map(n => n.position.y)) + 170 }, props.catalogue);
    if (!result.id) return;
    graph.value = result.graph;
    pick(result.id);
    if (narrow.value) drawer.value = 'config';
}
const dropped = ({ type, position }) => { const entry = entryOf(props.catalogue, type); if (entry && entry.allowed !== false) add(entry, position); };
const wire = ({ source, target, branch }) => { graph.value = connect(graph.value, source, target, branch, props.catalogue); };
function removeSelected() {
    if (selectedEdge.value) graph.value = removeEdge(graph.value, selectedEdge.value);
    else if (selected.value) graph.value = removeNode(graph.value, selected.value);
    else return;
    selected.value = selectedEdge.value = null;
}
const dropNodes = ids => { for (const id of ids) graph.value = removeNode(graph.value, id); if (ids.includes(selected.value)) selected.value = null; };
const dropEdges = ids => { for (const id of ids) graph.value = removeEdge(graph.value, id); };

// Save, switch, delete, import, restore
const saving = ref(false);
const saveErrors = ref([]);
const flashError = ref('');
const firstError = bag => Object.values(bag ?? {}).flat()[0] ?? t('That did not work.');
function save() {
    saveErrors.value = [];
    router.put(props.urls.save, { name: name.value, description: description.value, graph: graph.value, note: note.value || null }, {
        preserveScroll: true, preserveState: true,
        onStart: () => { saving.value = true; },
        onFinish: () => { saving.value = false; },
        onSuccess: () => { saved.value = snapshot(); note.value = ''; },
        onError: bag => { saveErrors.value = Object.values(bag).flat(); },
    });
}
function toggle() {
    flashError.value = '';
    router.post(props.workflow.enabled ? props.urls.disable : props.urls.enable, {}, { preserveScroll: true, preserveState: true, onError: bag => { flashError.value = firstError(bag); } });
}
const dialog = ref(null); // 'delete' | 'restore' | 'real' | 'test'
const restoring = ref(null);
const testError = ref('');
function runTest({ dry, member }) {
    if (!dry && hasDestructive(graph.value, props.catalogue) && dialog.value !== 'real') { pendingRun.value = { dry, member }; dialog.value = 'real'; return; }
    testError.value = '';
    router.post(props.urls.run, { dry, member: member?.id ?? null }, { onError: bag => { testError.value = firstError(bag); dialog.value = 'test'; } });
}
const pendingRun = ref(null);
const importer = ref(null);
const importError = ref('');
function importFile(event) {
    const file = event.target.files?.[0];
    importError.value = '';
    if (file) router.post(props.urls.import, { file }, { forceFormData: true, onError: bag => { importError.value = firstError(bag); } });
    event.target.value = '';
}
const restore = () => router.post(restoring.value.restore, {}, { preserveScroll: true, onFinish: () => { dialog.value = restoring.value = null; } });
const destroy = () => router.delete(props.urls.destroy);

// Narrow screens, unsaved changes
let media;
const syncNarrow = () => { narrow.value = media.matches; if (!narrow.value) drawer.value = null; };
const leaving = event => { if (dirty.value) { event.preventDefault(); event.returnValue = ''; } };
// Inertia links don't fire beforeunload: ask before leaving the page with unsaved changes.
let stopGuard = null;
onMounted(() => {
    stopGuard = router.on('before', event => {
        if (dirty.value && event.detail.visit.method === 'get' && !window.confirm(t('You have unsaved changes. Leave without saving?'))) event.preventDefault();
    });
    media = window.matchMedia('(max-width: 899px)');
    syncNarrow();
    media.addEventListener('change', syncNarrow);
    window.addEventListener('beforeunload', leaving);
});
onBeforeUnmount(() => { stopGuard?.(); media?.removeEventListener('change', syncNarrow); window.removeEventListener('beforeunload', leaving); });

const tab = ref('problems');
const tabs = computed(() => [
    { key: 'problems', label: t('Problems'), icon: ListChecks, count: problems.value.length },
    { key: 'versions', label: t('Versions'), icon: History, count: props.versions.length },
    { key: 'runs', label: t('Recent runs'), icon: Workflow, count: props.recent.length },
]);
const runTone = { succeeded: ['Succeeded', 'ok'], failed: ['Failed', 'fail'], running: ['Running', 'info'], queued: ['Queued', 'info'], waiting: ['Waiting', 'warn'], awaiting_approval: ['Waiting for approval', 'warn'], cancelled: ['Cancelled', 'off'] };
const runStatus = status => runTone[status] ?? [status, 'off'];
</script>

<template>
    <AppShell :title="workflow.name" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="wb">
            <Notice />
            <p v-if="flashError" class="cx-notice is-fail" role="alert"><TriangleAlert :size="17" aria-hidden="true" />{{ flashError }}</p>
            <p v-if="importError" class="cx-notice is-fail" role="alert"><TriangleAlert :size="17" aria-hidden="true" />{{ importError }}</p>

            <header class="wb-bar">
                <Link :href="urls.workflows" class="wb-back"><ArrowLeft :size="15" aria-hidden="true" />{{ t('All workflows') }}</Link>
                <div class="wb-titles">
                    <label class="wb-name"><span class="sr-only">{{ t('Workflow name') }}</span><input v-model="name" type="text" maxlength="120" required :placeholder="t('Workflow name')"></label>
                    <label class="wb-desc"><span class="sr-only">{{ t('Description') }}</span><input v-model="description" type="text" maxlength="500" :placeholder="t('What does this workflow do?')"></label>
                </div>
                <div class="wb-actions">
                    <StatusBadge :status="workflow.enabled ? 'ok' : 'off'" :label="workflow.enabled ? t('On') : t('Off')" />
                    <span v-if="dirty" class="wb-dirty" role="status"><span class="wb-dirty-dot" aria-hidden="true" />{{ t('Unsaved changes') }}</span>
                    <label class="wb-note"><span class="sr-only">{{ t('Version note') }}</span><input v-model="note" type="text" maxlength="200" :placeholder="t('Version note (optional)')"></label>
                    <button type="button" class="cx-btn is-primary" :disabled="saving || !name.trim()" @click="save"><Save :size="15" />{{ saving ? t('Saving…') : t('Save') }}</button>
                    <button type="button" class="cx-btn" role="switch" :aria-checked="workflow.enabled" :disabled="!workflow.enabled && dirty" :title="!workflow.enabled && dirty ? t('Save your changes before turning it on.') : undefined" @click="toggle"><Power :size="15" />{{ workflow.enabled ? t('Turn off') : t('Turn on') }}</button>
                    <button type="button" class="cx-btn" @click="dialog = 'test'"><FlaskConical :size="15" />{{ t('Test') }}</button>
                    <a class="cx-btn" :href="urls.export" download><Download :size="15" />{{ t('Export') }}</a>
                    <button type="button" class="cx-btn" @click="importer.click()"><Upload :size="15" />{{ t('Import') }}</button>
                    <input ref="importer" type="file" accept=".json,application/json" class="sr-only" tabindex="-1" :aria-label="t('Import a workflow file')" @change="importFile">
                    <button type="button" class="cx-btn is-ghost" @click="dialog = 'delete'"><Trash2 :size="15" />{{ t('Delete') }}</button>
                </div>
            </header>
            <ul v-if="saveErrors.length" class="cx-notice is-fail wb-save-errors" role="alert"><li v-for="(message, i) in saveErrors" :key="i">{{ message }}</li></ul>

            <div class="wb-editor" :class="{ 'is-drawer': drawer }">
                <aside id="wb-palette" class="wb-side wb-left" :class="{ 'is-open': drawer === 'palette' }" :aria-label="t('Steps')">
                    <NodePalette :catalogue="catalogue" :trigger-taken="triggerTaken" :full="full" @add="add($event)" />
                </aside>
                <div class="wb-middle">
                    <div class="wb-tools">
                        <button type="button" class="cx-btn wb-narrow-only" :aria-expanded="drawer === 'palette'" aria-controls="wb-palette" @click="drawer = drawer === 'palette' ? null : 'palette'"><PanelLeft :size="15" />{{ t('Steps') }}</button>
                        <span class="cx-hint wb-count" role="status">{{ tc(':count step|:count steps', graph.nodes.length) }}<template v-if="checking"> · {{ t('Checking…') }}</template><template v-else-if="validationUnavailable"> · {{ t('Validation unavailable') }}</template><template v-else-if="problems.length"> · {{ tc(':count problem|:count problems', problems.length) }}</template></span>
                        <button type="button" class="cx-btn" :disabled="!canUndo || saving" @click="undo"><Undo2 :size="15" aria-hidden="true" />{{ t('Undo') }}</button>
                        <button type="button" class="cx-btn" :disabled="!canRedo || saving" @click="redo"><Redo2 :size="15" aria-hidden="true" />{{ t('Redo') }}</button>
                        <button type="button" class="cx-btn" :disabled="!graph.nodes.length || saving" @click="arrange">{{ t('Arrange steps') }}</button>
                        <select class="wb-step-picker" :value="selected ?? ''" :aria-label="t('Select step')" @change="pick($event.target.value || null)">
                            <option value="">{{ t('Select step') }}</option>
                            <option v-for="step in graph.nodes" :key="step.id" :value="step.id">{{ titleOf(step) }}</option>
                        </select>
                        <button type="button" class="cx-btn" :disabled="!selected && !selectedEdge" @click="removeSelected"><Trash2 :size="15" />{{ selectedEdge ? t('Delete connection') : t('Delete step') }}</button>
                        <button type="button" class="cx-btn wb-narrow-only" :disabled="!node" :aria-expanded="drawer === 'config'" aria-controls="wb-config" @click="drawer = drawer === 'config' ? null : 'config'"><PanelRight :size="15" />{{ t('Settings') }}</button>
                    </div>
                    <div class="wb-stage">
                        <WorkflowCanvas :arrange-revision="arrangeRevision" :graph="graph" :catalogue="catalogue" :options="options" :errors="errors" :selected="selected" :selected-edge="selectedEdge"
                            @select="pick" @select-edge="id => { selectedEdge = id; selected = null; }" @move="(id, p) => graph = moveNode(graph, id, p)" @connect="wire" @drop="dropped"
                            @remove-nodes="dropNodes" @remove-edges="dropEdges" />
                        <div v-if="!graph.nodes.length" class="wb-empty"><EmptyState :icon="Mouse" :title="t('Start with a trigger')" :text="t('Drag a trigger from the left onto the canvas, or press its Add button.')" /></div>
                    </div>
                </div>
                <aside id="wb-config" class="wb-side wb-right" :class="{ 'is-open': drawer === 'config' }" :aria-label="t('Step settings')">
                    <NodeConfigPanel v-if="node" :key="node.id" :graph="graph" :node="node" :catalogue="catalogue" :options="options" :errors="nodeErrors(node.id)"
                        @update="(field, value) => graph = setConfig(graph, node.id, field, value)" @remove="removeSelected"
                        @connect="c => wire({ source: node.id, ...c })" @disconnect="id => graph = removeEdge(graph, id)" />
                    <p v-else class="cx-hint wb-none">{{ t('Select a step to change its settings.') }}</p>
                </aside>
                <button v-if="drawer" type="button" class="wb-scrim" :aria-label="t('Close panel')" @click="drawer = null" />
            </div>

            <Panel flush>
                <div class="wb-tabs" role="tablist" :aria-label="t('Workflow details')">
                    <button v-for="x in tabs" :key="x.key" :id="`wb-tab-${x.key}`" type="button" role="tab" class="wb-tab" :aria-selected="tab === x.key" :aria-controls="`wb-panel-${x.key}`" @click="tab = x.key">
                        <component :is="x.icon" :size="15" aria-hidden="true" />{{ x.label }}<span v-if="x.count" class="cx-nav-count">{{ x.count }}</span>
                    </button>
                </div>
                <div v-show="tab === 'problems'" id="wb-panel-problems" role="tabpanel" aria-labelledby="wb-tab-problems" class="wb-pane">
                    <p v-if="checking" class="cx-hint" role="status">{{ t('Checking…') }}</p>
                    <p v-else-if="validationUnavailable" class="cx-hint" role="status">{{ t('Validation unavailable. Save checks the graph on the server.') }}</p>
                    <ul v-else-if="problems.length" class="wb-list">
                        <li v-for="(p, i) in problems" :key="i">
                            <TriangleAlert :size="15" class="wb-fail" aria-hidden="true" />
                            <span>{{ p.message }}</span>
                            <button v-if="p.id && graph.nodes.some(n => n.id === p.id)" type="button" class="cx-btn is-sm" @click="pick(p.id)">{{ titleOf(graph.nodes.find(n => n.id === p.id)) }}</button>
                        </li>
                    </ul>
                    <p v-else class="cx-hint" role="status">{{ t('No problems found. This workflow can be turned on.') }}</p>
                </div>
                <div v-show="tab === 'versions'" id="wb-panel-versions" role="tabpanel" aria-labelledby="wb-tab-versions" class="wb-pane">
                    <ul class="wb-list">
                        <li v-for="v in versions" :key="v.id">
                            <div class="wb-grow"><strong>{{ t('Version :number', { number: v.number }) }}</strong>
                                <StatusBadge v-if="v.active" status="ok" :label="t('Active')" />
                                <div class="cx-hint">{{ v.note || t('No note') }} · {{ v.by ?? t('Unknown') }} · <time :datetime="v.at" :title="dateTime(v.at)">{{ relative(v.at) }}</time></div></div>
                            <button type="button" class="cx-btn" :disabled="v.active" @click="restoring = v; dialog = 'restore'"><RotateCcw :size="15" />{{ t('Restore') }}</button>
                        </li>
                    </ul>
                </div>
                <div v-show="tab === 'runs'" id="wb-panel-runs" role="tabpanel" aria-labelledby="wb-tab-runs" class="wb-pane">
                    <ul v-if="recent.length" class="wb-list">
                        <li v-for="r in recent" :key="r.id">
                            <div class="wb-grow"><Link class="cx-link" :href="r.url">{{ t('Run #:id', { id: r.id }) }}</Link>
                                <StatusBadge :status="runStatus(r.status)[1]" :label="t(runStatus(r.status)[0])" /><StatusBadge v-if="r.dry" status="info" :label="t('Dry-run')" />
                                <div class="cx-hint">{{ r.subject ?? t('No member') }} · {{ t(triggerLabel(r.trigger)) }} · <time :datetime="r.createdAt" :title="dateTime(r.createdAt)">{{ relative(r.createdAt) }}</time></div>
                                <div v-if="r.error" class="cx-hint wb-fail">{{ r.error }}</div></div>
                        </li>
                    </ul>
                    <p v-else class="cx-hint">{{ t('This workflow has not run yet.') }}</p>
                </div>
            </Panel>
        </div>

        <TestDialog :open="dialog === 'test'" :members-url="urls.members" :enabled="workflow.enabled" :dirty="dirty" :error="testError" @close="dialog = null" @run="runTest" />
        <ConfirmDialog :open="dialog === 'real'" :title="t('Run for real?')" :confirm-label="t('Run for real')" danger :acknowledge="t('I understand this can remove access.')" @close="dialog = 'test'" @confirm="runTest({ ...pendingRun })">
            <p>{{ t('This workflow has steps that take access away. Running it for real will start them now.') }}</p>
        </ConfirmDialog>
        <ConfirmDialog :open="dialog === 'delete'" :title="t('Delete this workflow?')" :confirm-label="t('Delete')" danger @close="dialog = null" @confirm="destroy">
            <p>{{ t('The workflow and its versions are removed. Past runs stay in the history.') }}</p>
        </ConfirmDialog>
        <ConfirmDialog :open="dialog === 'restore'" :title="t('Restore this version?')" :confirm-label="t('Restore')" @close="dialog = null" @confirm="restore">
            <p>{{ t('Version :number becomes the active version. Unsaved changes here are lost.', { number: restoring?.number }) }}</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style>
.wb { display: grid; gap: 1rem; }
.wb-bar { display: grid; gap: .6rem; padding: .85rem 1rem; border: 1px solid var(--cx-line); border-radius: var(--cx-radius); background: var(--cx-surface); }
.wb-back { display: inline-flex; align-items: center; gap: .3rem; width: fit-content; color: var(--cx-muted); font-size: .82rem; text-decoration: none; min-height: 2.75rem; }
.wb-back:hover { color: var(--cx-text); }
.wb-titles { display: grid; gap: .25rem; }
.wb-name input { width: 100%; border: 1px solid transparent; background: transparent; font: inherit; font-size: 1.35rem; font-weight: 700; padding: .2rem .4rem; border-radius: var(--cx-radius-sm); color: var(--cx-text); min-height: 2.75rem; }
.wb-desc input { width: 100%; border: 1px solid transparent; background: transparent; font: inherit; color: var(--cx-muted); padding: .2rem .4rem; border-radius: var(--cx-radius-sm); min-height: 2.75rem; }
.wb-name input:hover, .wb-desc input:hover, .wb-name input:focus, .wb-desc input:focus { border-color: var(--cx-line-strong); background: var(--cx-surface-2); }
.wb-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.wb-actions .cx-btn, .wb-tools .cx-btn { min-height: 2.75rem; }
.wb-note input { min-height: 2.75rem; width: 13rem; }
.wb-dirty { display: inline-flex; align-items: center; gap: .35rem; font-size: .8rem; font-weight: 650; color: var(--cx-warn); }
.wb-dirty-dot { width: .55rem; height: .55rem; border-radius: 50%; background: var(--cx-warn); }
.wb-save-errors { list-style: none; margin: 0; flex-direction: column; gap: .2rem; }

.wb-editor { position: relative; display: grid; grid-template-columns: 17.5rem minmax(0, 1fr) 20rem; height: clamp(34rem, 76vh, 58rem); border: 1px solid var(--cx-line); border-radius: var(--cx-radius); overflow: hidden; background: var(--cx-surface); }
.wb-side { overflow: auto; padding: .85rem; background: var(--cx-surface); }
.wb-left { border-right: 1px solid var(--cx-line); }
.wb-right { border-left: 1px solid var(--cx-line); }
.wb-none { margin: 0; }
.wb-middle { display: grid; grid-template-rows: auto minmax(0, 1fr); min-width: 0; }
.wb-tools { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; padding: .5rem .75rem; border-bottom: 1px solid var(--cx-line); }
.wb-count { margin-right: auto; }
.wb-step-picker { min-height: 2.75rem; min-width: 0; max-width: min(100%, 16rem); }
.wb-tools { background: var(--cx-surface); }
.wb-stage { background: var(--cx-surface-2); }
.wb-stage { position: relative; min-height: 0; }
.wb-stage > .wb-canvas { height: 100%; }
.wb-empty { position: absolute; inset: 0; display: grid; place-items: center; pointer-events: none; }
.wb-narrow-only, .wb-scrim { display: none; }

.wb-tabs { display: flex; gap: .25rem; padding: 0 .5rem; border-bottom: 1px solid var(--cx-line); overflow-x: auto; }
.wb-tab { position: relative; display: inline-flex; align-items: center; gap: .4rem; min-height: 2.75rem; padding: 0 .8rem; border: 0; background: transparent; color: var(--cx-muted); font: inherit; font-weight: 600; font-size: .85rem; cursor: pointer; white-space: nowrap; }
.wb-tab:hover, .wb-tab[aria-selected="true"] { color: var(--cx-text); }
.wb-tab[aria-selected="true"]::after { content: ""; position: absolute; left: .5rem; right: .5rem; bottom: -1px; height: 2px; background: var(--cx-accent); border-radius: 2px; }
.wb-pane { padding: 1rem; }
.wb-list { list-style: none; margin: 0; padding: 0; display: grid; gap: .5rem; }
.wb-list li { display: flex; align-items: center; gap: .6rem; padding: .5rem .6rem; border: 1px solid var(--cx-line); border-radius: var(--cx-radius-sm); }
.wb-grow { flex: 1; min-width: 0; display: flex; flex-wrap: wrap; gap: .2rem .6rem; align-items: center; }
.wb-grow .cx-hint { flex-basis: 100%; }
.wb-fail { color: var(--cx-fail); flex: none; }
.wb-grow .wb-fail { flex: 1 1 100%; }

@media (max-width: 899px) {
    .wb-editor { grid-template-columns: minmax(0, 1fr); }
    .wb-narrow-only { display: inline-flex; }
    .wb-side { position: absolute; top: 0; bottom: 0; z-index: 20; width: min(22rem, 90%); visibility: hidden; transition: transform .2s ease; box-shadow: var(--cx-shadow); }
    .wb-left { left: 0; transform: translateX(-105%); border-right: 1px solid var(--cx-line); }
    .wb-right { right: 0; transform: translateX(105%); }
    .wb-side.is-open { visibility: visible; transform: none; }
    .wb-scrim { display: block; position: absolute; inset: 0; z-index: 15; border: 0; background: rgb(10 12 18 / 35%); cursor: pointer; }
    .wb-note input { width: 100%; }
}
@media (prefers-reduced-motion: reduce) { .wb-side { transition: none; } }
</style>
