<script setup>
import { Plus, Search } from '../../../theme/icons.js';
import { computed, ref } from 'vue';
import { t } from '../../support/i18n.js';
import { KINDS } from '../../support/workflowGraph.js';
import { CATEGORY_LABELS, iconFor, KIND_LABELS } from './nodeKinds.js';

const props = defineProps({ catalogue: Array, triggerTaken: Boolean, full: Boolean });
const emit = defineEmits(['add']);
const term = ref('');
const kindFilter = ref('all');

const groups = computed(() => {
    const needle = term.value.trim().toLowerCase();
    const match = entry => !needle || `${t(entry.label)} ${t(entry.description)}`.toLowerCase().includes(needle);
    return KINDS.filter(kind => kindFilter.value === 'all' || kind === kindFilter.value).map(kind => {
        const entries = props.catalogue.filter(entry => entry.kind === kind && match(entry));
        const categories = [...new Set(entries.map(entry => entry.category))];
        return { kind, sections: categories.map(category => ({ category, entries: entries.filter(entry => entry.category === category) })) };
    }).filter(group => group.sections.length);
});
const reason = entry => {
    if (entry.allowed === false) return t('Your role may not use this step.');
    if (entry.kind === 'trigger' && props.triggerTaken) return t('A workflow has one trigger.');
    if (props.full) return t('A workflow can have at most 60 steps.');
    return null;
};
function start(event, entry) {
    if (reason(entry)) return event.preventDefault();
    event.dataTransfer.setData('application/x-clubarr-node', entry.type);
    event.dataTransfer.effectAllowed = 'copy';
}
</script>

<template>
    <div class="wb-palette">
        <label class="wb-search"><Search data-icon-role="inline" aria-hidden="true" /><span class="sr-only">{{ t('Search steps') }}</span>
            <input v-model="term" type="search" :placeholder="t('Search steps')"></label>
        <label class="wb-kind-filter"><span>{{ t('Step type') }}</span>
            <select v-model="kindFilter">
                <option value="all">{{ t('All step types') }}</option>
                <option v-for="kind in KINDS" :key="kind" :value="kind">{{ t(KIND_LABELS[kind]) }}</option>
            </select>
        </label>
        <p class="cx-hint">{{ t('Drag a step onto the canvas, or press Add to put it below the selected step.') }}</p>
        <p v-if="!groups.length" class="cx-hint" role="status">{{ t('No step matches that search.') }}</p>
        <section v-for="group in groups" :key="group.kind" class="wb-group">
            <h3>{{ t(KIND_LABELS[group.kind]) }}</h3>
            <template v-for="section in group.sections" :key="section.category">
                <h4 v-if="group.sections.length > 1">{{ t(CATEGORY_LABELS[section.category] ?? section.category) }}</h4>
                <ul>
                    <li v-for="entry in section.entries" :key="entry.type" class="wb-item" :class="[`is-${entry.kind}`, { 'is-off': reason(entry) }]"
                        :draggable="!reason(entry)" @dragstart="start($event, entry)">
                        <component :is="iconFor(entry.type, entry.kind)" data-icon-role="action" aria-hidden="true" class="wb-item-icon" />
                        <div class="wb-item-text">
                            <strong>{{ t(entry.label) }}<span v-if="entry.destructive" class="wb-dot" :title="t('Destructive')"><span class="sr-only">{{ t('Destructive') }}</span></span></strong>
                            <small>{{ reason(entry) ?? t(entry.description) }}</small>
                        </div>
                        <button type="button" class="wb-add" :disabled="!!reason(entry)" :aria-label="`${t('Add')}: ${t(entry.label)}`" @click="emit('add', entry)"><Plus data-icon-role="feedback" /></button>
                    </li>
                </ul>
            </template>
        </section>
    </div>
</template>

<style src="../../../theme/components/automation/NodePalette.css"></style>
