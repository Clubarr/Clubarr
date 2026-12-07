<script setup>
import { Link2, Trash2, TriangleAlert, Unlink } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { t } from '../../support/i18n.js';
import { entryOf, visibleFields } from '../../support/workflowGraph.js';
import FieldInput from './FieldInput.vue';
import { iconFor } from './nodeKinds.js';

const props = defineProps({ graph: Object, node: Object, catalogue: Array, options: Object, errors: Array });
const emit = defineEmits(['update', 'remove', 'connect', 'disconnect']);
const entry = computed(() => entryOf(props.catalogue, props.node.type));
const fields = computed(() => (entry.value ? visibleFields(entry.value, props.node.config ?? {}) : { main: [], advanced: [] }));
const label = n => {
    const e = entryOf(props.catalogue, n.type);
    return `${props.graph.nodes.indexOf(n) + 1}. ${e ? t(e.label) : n.type}`;
};
const isCondition = computed(() => entry.value?.kind === 'condition');
const targets = computed(() => props.graph.nodes.filter(n => n.id !== props.node.id && entryOf(props.catalogue, n.type)?.kind !== 'trigger'));
const outgoing = computed(() => props.graph.edges.filter(edge => edge.source === props.node.id));
const target = ref('');
const branch = ref('true');
function connect() {
    if (!target.value) return;
    emit('connect', { target: target.value, branch: isCondition.value ? branch.value : null });
    target.value = '';
}
const nameOf = id => label(props.graph.nodes.find(n => n.id === id) ?? { type: id });
const fieldId = name => `wb-f-${props.node.id}-${name}`;
</script>

<template>
    <div v-if="entry" class="wb-config">
        <header class="wb-config-head">
            <component :is="iconFor(node.type, entry.kind)" :size="18" aria-hidden="true" />
            <div><h3>{{ t(entry.label) }}</h3><p class="cx-hint">{{ t(entry.description) }}</p></div>
        </header>
        <p v-if="entry.allowed === false" class="cx-notice is-warn" role="note"><TriangleAlert :size="16" aria-hidden="true" />{{ t('Your role may not use this step.') }}</p>
        <p v-if="entry.destructive" class="cx-notice is-fail" role="note"><TriangleAlert :size="16" aria-hidden="true" />{{ t('This step takes something away from members.') }}</p>
        <ul v-if="errors?.length" class="wb-errors" role="alert"><li v-for="(message, i) in errors" :key="i">{{ message }}</li></ul>

        <FieldInput v-for="field in fields.main" :key="field.name" :id="fieldId(field.name)" :field="field" :value="node.config?.[field.name]" :options="options" :config="node.config"
            @update="v => emit('update', field.name, v)" />
        <details v-if="fields.advanced.length" class="wb-more">
            <summary>{{ t('More') }}</summary>
            <FieldInput v-for="field in fields.advanced" :key="field.name" :id="fieldId(field.name)" :field="field" :value="node.config?.[field.name]" :options="options" :config="node.config"
                @update="v => emit('update', field.name, v)" />
        </details>

        <section class="wb-links" :aria-label="t('Connections')">
            <h4>{{ t('Connections') }}</h4>
            <ul v-if="outgoing.length">
                <li v-for="edge in outgoing" :key="edge.id">
                    <span><strong v-if="edge.branch">{{ edge.branch === 'true' ? t('Yes') : t('No') }}: </strong>{{ nameOf(edge.target) }}</span>
                    <button type="button" class="cx-icon-btn wb-icon44" :aria-label="t('Remove connection to :name', { name: nameOf(edge.target) })" @click="emit('disconnect', edge.id)"><Unlink :size="16" /></button>
                </li>
            </ul>
            <p v-else-if="entry.type !== 'flow.stop'" class="cx-hint">{{ t('Nothing follows this step yet.') }}</p>
            <template v-if="entry.type !== 'flow.stop'">
                <div class="wb-field"><label class="cx-field" :for="fieldId('connect')">{{ t('Connect to…') }}</label>
                    <select :id="fieldId('connect')" v-model="target"><option value="">{{ t('Choose a step') }}</option><option v-for="n in targets" :key="n.id" :value="n.id">{{ label(n) }}</option></select></div>
                <div v-if="isCondition" class="wb-field"><label class="cx-field" :for="fieldId('branch')">{{ t('When the answer is') }}</label>
                    <select :id="fieldId('branch')" v-model="branch"><option value="true">{{ t('Yes') }}</option><option value="false">{{ t('No') }}</option></select></div>
                <button type="button" class="cx-btn wb-big" :disabled="!target" @click="connect"><Link2 :size="15" /> {{ t('Connect') }}</button>
            </template>
        </section>

        <button type="button" class="cx-btn is-danger wb-big" @click="emit('remove')"><Trash2 :size="15" /> {{ t('Delete step') }}</button>
    </div>
</template>

<style>
.wb-config { display: grid; gap: .8rem; align-content: start; }
.wb-config-head { display: flex; gap: .6rem; align-items: flex-start; }
.wb-config-head h3 { margin: 0; font-size: 1rem; }
.wb-config-head p { margin: .15rem 0 0; }
.wb-errors { margin: 0; padding: .5rem .5rem .5rem 1.5rem; border-radius: var(--cx-radius-sm); background: var(--cx-fail-soft); color: var(--cx-fail); font-size: .82rem; }
.wb-more { border-top: 1px solid var(--cx-line); padding-top: .5rem; display: grid; gap: .8rem; }
.wb-more summary { cursor: pointer; font-weight: 650; font-size: .84rem; min-height: 2.75rem; display: flex; align-items: center; }
.wb-links { display: grid; gap: .6rem; border-top: 1px solid var(--cx-line); padding-top: .7rem; }
.wb-links h4 { margin: 0; font-size: .86rem; }
.wb-links ul { list-style: none; margin: 0; padding: 0; display: grid; gap: .25rem; }
.wb-links li { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .84rem; }
.wb-icon44 { width: 2.75rem; height: 2.75rem; }
.wb-big { min-height: 2.75rem; justify-content: center; }
</style>
