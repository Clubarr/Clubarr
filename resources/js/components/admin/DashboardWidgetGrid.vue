<script setup>
import { ArrowDown, ArrowUp, LayoutGrid, RotateCcw } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { dashboardWidgets, normalizeLayout, moveWidget, resizeWidget, visibleWidgets } from '../../support/dashboardLayout.js';

const props = defineProps({ data: { type: Object, required: true } });
const layout = ref(normalizeLayout(null));
const editing = ref(false);
const announcement = ref('');
const labels = Object.fromEntries(dashboardWidgets.map(widget => [widget.id, widget.label]));
const widgets = computed(() => visibleWidgets(layout.value, props.data).filter(widget => widget.id !== 'plugins'
    || !Array.isArray(props.data.pluginWidgets) || props.data.pluginWidgets.length > 0));
function move(id, direction) {
    layout.value = moveWidget(layout.value, id, direction, widgets.value.map(widget => widget.id));
    announcement.value = labels[id] + ' moved to position ' + (widgets.value.findIndex(widget => widget.id === id) + 1);
}
function resize(id, size) {
    layout.value = resizeWidget(layout.value, id, size);
    announcement.value = labels[id] + ' width changed to ' + (size === 'wide' ? 'full' : 'half');
}
function reset() {
    layout.value = normalizeLayout(null);
    announcement.value = 'Default dashboard layout restored';
}
</script>

<template>
    <div class="widget-engine">
        <div class="widget-toolbar">
            <div>
                <strong>Dashboard widgets</strong>
                <p v-if="editing" class="widget-hint">Move sections up or down and choose their width. Changes are temporary for this page visit.</p>
            </div>
            <div class="widget-actions">
                <button v-if="editing" type="button" class="cx-btn" @click="reset"><RotateCcw :size="16" aria-hidden="true" /> Reset layout</button>
                <button type="button" class="cx-btn" :aria-pressed="editing" @click="editing = !editing"><LayoutGrid :size="16" aria-hidden="true" />{{ editing ? 'Done' : 'Edit layout' }}</button>
            </div>
        </div>
        <span class="sr-only" role="status">{{ announcement }}</span>
        <div class="widget-grid" :class="{ 'is-editing': editing }">
            <div v-for="(widget, index) in widgets" :key="widget.id" class="widget-cell" :class="{ 'is-wide': widget.size === 'wide' }">
                <div v-if="editing" class="widget-controls">
                    <strong>{{ labels[widget.id] }}</strong>
                    <div class="widget-actions">
                        <button type="button" class="cx-btn" :aria-label="'Move ' + labels[widget.id] + ' up'" :disabled="index === 0" @click="move(widget.id, -1)"><ArrowUp :size="16" aria-hidden="true" /></button>
                        <button type="button" class="cx-btn" :aria-label="'Move ' + labels[widget.id] + ' down'" :disabled="index === widgets.length - 1" @click="move(widget.id, 1)"><ArrowDown :size="16" aria-hidden="true" /></button>
                        <select :value="widget.size" :aria-label="labels[widget.id] + ' width'" @change="resize(widget.id, $event.target.value)">
                            <option value="wide">Full width</option><option value="half">Half width</option>
                        </select>
                    </div>
                </div>
                <slot :name="widget.id" />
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
