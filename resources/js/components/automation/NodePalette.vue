<script setup>
import { Plus, Search } from 'lucide-vue-next';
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
        <label class="wb-search"><Search :size="15" aria-hidden="true" /><span class="sr-only">{{ t('Search steps') }}</span>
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
                        <component :is="iconFor(entry.type, entry.kind)" :size="16" aria-hidden="true" class="wb-item-icon" />
                        <div class="wb-item-text">
                            <strong>{{ t(entry.label) }}<span v-if="entry.destructive" class="wb-dot" :title="t('Destructive')"><span class="sr-only">{{ t('Destructive') }}</span></span></strong>
                            <small>{{ reason(entry) ?? t(entry.description) }}</small>
                        </div>
                        <button type="button" class="wb-add" :disabled="!!reason(entry)" :aria-label="`${t('Add')}: ${t(entry.label)}`" @click="emit('add', entry)"><Plus :size="17" /></button>
                    </li>
                </ul>
            </template>
        </section>
    </div>
</template>

<style>
.wb-kind-filter { display: grid; gap: .3rem; font-size: .8rem; color: var(--cx-muted); }
.wb-kind-filter select { min-height: 44px; width: 100%; }
.wb-palette { display: grid; gap: .6rem; align-content: start; }
.wb-search { display: flex; align-items: center; gap: .5rem; padding: 0 .7rem; border: 1px solid var(--cx-line-strong); border-radius: var(--cx-radius-sm); background: var(--cx-surface); min-height: 2.75rem; }
.wb-search input { border: 0; background: transparent; flex: 1; min-width: 0; outline-offset: 6px; color: var(--cx-text); font: inherit; }
.wb-group h3 { margin: .4rem 0 .3rem; font-size: .72rem; letter-spacing: .06em; text-transform: uppercase; color: var(--cx-muted); }
.wb-group h4 { margin: .5rem 0 .25rem; font-size: .78rem; color: var(--cx-faint); font-weight: 650; }
.wb-group ul { list-style: none; margin: 0; padding: 0; display: grid; gap: .35rem; }
.wb-item { display: flex; align-items: center; gap: .5rem; padding: .35rem .35rem .35rem .6rem; border: 1px solid var(--cx-line); border-left: 3px solid var(--wb-kind, var(--cx-off)); border-radius: var(--cx-radius-sm); background: var(--cx-surface); cursor: grab; }
.wb-item.is-trigger { --wb-kind: var(--cx-accent); }
.wb-item.is-condition { --wb-kind: var(--cx-info); }
.wb-item.is-action { --wb-kind: var(--cx-ok); }
.wb-item.is-off { opacity: .6; cursor: not-allowed; }
.wb-item-icon { color: var(--wb-kind); flex: none; }
.wb-item-text { display: grid; gap: .1rem; min-width: 0; flex: 1; }
.wb-item-text strong { font-size: .83rem; }
.wb-item-text small { color: var(--cx-muted); font-size: .72rem; line-height: 1.3; }
.wb-dot { display: inline-block; width: .5rem; height: .5rem; margin-left: .35rem; border-radius: 50%; background: var(--cx-fail); }
.wb-add { flex: none; display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border: 1px solid var(--cx-line); border-radius: var(--cx-radius-sm); background: var(--cx-surface-2); color: var(--cx-text); cursor: pointer; }
.wb-add:hover:not(:disabled) { background: var(--cx-accent-soft); border-color: var(--cx-accent); color: var(--cx-accent-ink); }
.wb-add:disabled { cursor: not-allowed; }
</style>
