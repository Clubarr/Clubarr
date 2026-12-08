<script setup>
import { ArrowDown, ArrowUp, LayoutGrid, RotateCcw } from 'lucide-vue-next';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { dashboardWidgets, normalizeLayout, moveWidget, resizeWidget, visibleWidgets, setWidgetHidden } from '../../support/dashboardLayout.js';

const props = defineProps({ data: { type: Object, required: true }, initialLayout: Array, preferencesUrl: String });
const emit = defineEmits(['layout-change']);
const page = usePage();
const saved = ref(normalizeLayout(props.initialLayout));
const layout = ref(normalizeLayout(props.initialLayout));
const editing = ref(false);
const saving = ref(false);
const error = ref('');
const announcement = ref('');
const labels = Object.fromEntries(dashboardWidgets.map(widget => [widget.id, widget.label]));
const widgets = computed(() => visibleWidgets(layout.value, props.data, editing.value).filter(widget => widget.id !== 'plugins'
    || !Array.isArray(props.data.pluginWidgets) || props.data.pluginWidgets.length > 0));
const dirty = computed(() => JSON.stringify(saved.value) !== JSON.stringify(layout.value));
let controller;
let disposed = false;

watch(layout, value => emit('layout-change', value), { immediate: true });
watch(() => props.initialLayout, value => {
    if (!editing.value && !saving.value) {
        saved.value = normalizeLayout(value);
        layout.value = normalizeLayout(value);
    }
});
function move(id, direction) {
    if (saving.value) return;
    layout.value = moveWidget(layout.value, id, direction, widgets.value.map(widget => widget.id));
    announcement.value = labels[id] + ' moved to position ' + (widgets.value.findIndex(widget => widget.id === id) + 1);
}
function resize(id, size) {
    if (saving.value) return;
    layout.value = resizeWidget(layout.value, id, size);
    announcement.value = labels[id] + ' width changed to ' + (size === 'wide' ? 'full' : 'half');
}
function visibility(id, hidden) {
    if (saving.value) return;
    layout.value = setWidgetHidden(layout.value, id, hidden);
    announcement.value = labels[id] + (hidden ? ' hidden' : ' shown');
}
function reset() {
    if (saving.value) return;
    layout.value = normalizeLayout(null);
    error.value = '';
    announcement.value = 'Default layout selected; save to keep it';
}
function cancel() {
    if (saving.value) return;
    layout.value = normalizeLayout(saved.value);
    editing.value = false;
    error.value = '';
    announcement.value = 'Unsaved changes discarded';
}
async function save() {
    if (saving.value || !props.preferencesUrl) return;
    if (!dirty.value) { editing.value = false; error.value = ''; return; }
    saving.value = true;
    error.value = '';
    const request = new AbortController();
    controller = request;
    const timeout = setTimeout(() => request.abort(), 15000);
    try {
        const response = await fetch(props.preferencesUrl, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: request.signal,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify({ layout: layout.value }),
        });
        if (!response.ok || response.redirected) throw new Error('Save failed');
        const result = await response.json();
        if (!Array.isArray(result.layout)) throw new Error('Invalid preferences');
        if (disposed || request.signal.aborted) return;
        saved.value = normalizeLayout(result.layout);
        layout.value = normalizeLayout(result.layout);
        editing.value = false;
        announcement.value = 'Dashboard layout saved';
    } catch {
        if (!disposed) error.value = 'Could not save your layout. Your edits are still here; try again or cancel.';
    } finally {
        clearTimeout(timeout);
        if (!disposed) saving.value = false;
    }
}
onBeforeUnmount(() => { disposed = true; controller?.abort(); });
</script>

<template>
    <div class="widget-engine">
        <div id="dashboard-widget-editor" class="widget-toolbar">
            <div>
                <strong>Dashboard widgets</strong>
                <p v-if="editing" class="widget-hint">Move sections, set width and choose visibility. Save to keep your personal layout on every device.</p>
            </div>
            <div class="widget-actions">
                <template v-if="editing">
                    <button type="button" class="cx-btn" :disabled="saving" @click="reset"><RotateCcw :size="16" aria-hidden="true" /> Reset layout</button>
                    <button type="button" class="cx-btn" :disabled="saving" @click="cancel">Cancel</button>
                    <button type="button" class="cx-btn is-primary" :disabled="saving || !preferencesUrl" @click="save">{{ saving ? 'Saving…' : 'Save layout' }}</button>
                </template>
                <button v-else type="button" class="cx-btn" :disabled="!preferencesUrl" @click="editing = true"><LayoutGrid :size="16" aria-hidden="true" /> Edit layout</button>
            </div>
        </div>
        <p v-if="error" class="cx-notice is-fail" role="alert">{{ error }}</p>
        <p v-if="editing && dirty" class="widget-hint">Unsaved layout changes</p>
        <span class="sr-only" role="status">{{ announcement }}</span>
        <div class="widget-grid" :class="{ 'is-editing': editing }">
            <div v-for="(widget, index) in widgets" :key="widget.id" class="widget-cell" :class="{ 'is-wide': widget.size === 'wide' }">
                <div v-if="editing" class="widget-controls">
                    <strong>{{ labels[widget.id] }}</strong>
                    <div class="widget-actions">
                        <button type="button" class="cx-btn" :aria-label="'Move ' + labels[widget.id] + ' up'" :disabled="saving || index === 0" @click="move(widget.id, -1)"><ArrowUp :size="16" aria-hidden="true" /></button>
                        <button type="button" class="cx-btn" :aria-label="'Move ' + labels[widget.id] + ' down'" :disabled="saving || index === widgets.length - 1" @click="move(widget.id, 1)"><ArrowDown :size="16" aria-hidden="true" /></button>
                        <select :disabled="saving" :value="widget.size" :aria-label="labels[widget.id] + ' width'" @change="resize(widget.id, $event.target.value)">
                            <option value="wide">Full width</option><option value="half">Half width</option>
                        </select>
                        <label v-if="widget.id !== 'operations'" class="visibility-control"><input type="checkbox" :checked="!widget.hidden" :disabled="saving" :aria-label="'Show ' + labels[widget.id]" @change="visibility(widget.id, !$event.target.checked)"> Show</label>
                        <small v-else class="widget-hint">Always visible</small>
                    </div>
                </div>
                <slot v-if="!widget.hidden" :name="widget.id" />
                <p v-else class="widget-hint">Hidden from your dashboard</p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.widget-engine, .widget-grid { display: grid; gap: 1.4rem; min-width: 0; }
.widget-engine { container-type: inline-size; }
.widget-toolbar, .widget-controls { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
.widget-toolbar { padding: .8rem 1rem; border: 1px solid var(--cx-line); border-radius: .75rem; background: var(--cx-surface); }
.widget-hint { color: var(--cx-muted); font-size: .8rem; margin: .25rem 0 0; }
.widget-actions { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
.widget-actions button, .widget-actions select { min-height: 44px; }
.widget-actions select { max-width: 100%; }
.visibility-control { display: flex; align-items: center; gap: .35rem; min-height: 44px; font-size: .85rem; }
.visibility-control input { width: 1.15rem; height: 1.15rem; }
.widget-grid { grid-template-columns: minmax(0, 1fr); align-items: start; }
.widget-cell { min-width: 0; display: grid; gap: .65rem; }
.is-editing .widget-cell { border: 1px dashed var(--cx-line-strong); border-radius: .85rem; padding: .65rem; }
.widget-controls { padding: .25rem; }
.widget-controls strong { font-size: .85rem; overflow-wrap: anywhere; }
@container (min-width: 56rem) {
    .widget-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .widget-cell.is-wide { grid-column: 1 / -1; }
}
</style>
