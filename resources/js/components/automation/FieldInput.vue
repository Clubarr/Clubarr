<script setup>
import { computed } from 'vue';
import { t } from '../../support/i18n.js';

// One config field, drawn from its catalogue definition.
const props = defineProps({ field: Object, value: null, options: Object, config: Object, id: String });
const emit = defineEmits(['update']);
const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const model = computed({ get: () => props.value ?? '', set: v => emit('update', v === '' ? null : v) });
const number = computed({ get: () => props.value ?? '', set: v => emit('update', v === '' || v === null ? null : Number(v)) });
const list = computed(() => props.value ?? []);
const toggle = (item, on) => emit('update', on ? [...list.value, item] : list.value.filter(x => x !== item));
const library = computed(() => (props.options?.servers ?? []).find(s => s.id === props.config?.server)?.libraries ?? []);
const missing = server => (props.field.needs ?? []).filter(key => !server.capabilities?.includes(key)).map(key => t(props.options?.capabilities?.[key] ?? key));
const choices = computed(() => ({ group: props.options?.groups, template: props.options?.templates })[props.field.type] ?? []);
const eventGroups = computed(() => {
    const groups = new Map();
    for (const [key, label] of Object.entries(props.field.options ?? {})) {
        const group = props.field.groups?.[key] ?? '';
        if (!groups.has(group)) groups.set(group, []);
        groups.get(group).push({ key, label });
    }
    return [...groups].map(([label, entries]) => ({ label, entries }));
});
const hint = computed(() => `${props.id}-hint`);
</script>

<template>
    <fieldset v-if="field.type === 'weekdays' || field.type === 'libraries'" class="wb-field wb-fieldset" :aria-describedby="field.help ? hint : undefined">
        <legend>{{ t(field.label) }}</legend>
        <template v-if="field.type === 'weekdays'">
            <label v-for="(day, i) in WEEKDAYS" :key="day" class="cx-check"><input type="checkbox" :checked="list.includes(i)" @change="toggle(i, $event.target.checked)"> {{ t(day) }}</label>
        </template>
        <template v-else>
            <p v-if="!config?.server" class="cx-hint">{{ t('Choose a server first.') }}</p>
            <p v-else-if="!library.length" class="cx-hint">{{ t('This server has no libraries yet.') }}</p>
            <label v-for="lib in library" :key="lib.id" class="cx-check"><input type="checkbox" :checked="list.includes(lib.id)" @change="toggle(lib.id, $event.target.checked)"> {{ lib.name }}</label>
        </template>
        <small v-if="field.help" :id="hint" class="cx-hint">{{ t(field.help) }}</small>
    </fieldset>

    <div v-else-if="field.type === 'boolean'" class="wb-field">
        <label class="cx-check"><input type="checkbox" :checked="!!value" :aria-describedby="field.help ? hint : undefined" @change="emit('update', $event.target.checked)"> {{ t(field.label) }}</label>
        <small v-if="field.help" :id="hint" class="cx-hint">{{ t(field.help) }}</small>
    </div>

    <div v-else class="wb-field">
        <label class="cx-field" :for="id">{{ t(field.label) }}<span v-if="field.required" class="wb-req"> *<span class="sr-only"> {{ t('required') }}</span></span></label>
        <select v-if="field.type === 'select' || field.type === 'event'" :id="id" v-model="model" :required="field.required" :aria-describedby="field.help ? hint : undefined">
            <option v-if="!field.required || value === undefined || value === null" value="">{{ t('Choose…') }}</option>
            <template v-if="field.type === 'event' && field.groups">
                <optgroup v-for="group in eventGroups" :key="group.label" :label="t(group.label)">
                    <option v-for="entry in group.entries" :key="entry.key" :value="entry.key">{{ t(entry.label) }}</option>
                </optgroup>
            </template>
            <template v-else>
                <option v-for="(label, key) in field.options" :key="key" :value="key">{{ t(label) }}</option>
            </template>
        </select>
        <select v-else-if="field.type === 'server'" :id="id" v-model="model" :required="field.required" :aria-describedby="field.help ? hint : undefined">
            <option value="">{{ t('Choose…') }}</option>
            <option v-for="s in options?.servers" :key="s.id" :value="s.id" :disabled="missing(s).length > 0">{{ s.name }}<template v-if="missing(s).length"> {{ t('(not available: :what)', { what: missing(s).join(', ') }) }}</template></option>
        </select>
        <select v-else-if="field.type === 'group' || field.type === 'template'" :id="id" v-model="model" :required="field.required" :aria-describedby="field.help ? hint : undefined">
            <option value="">{{ t('Choose…') }}</option>
            <option v-for="c in choices" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
        <input v-else-if="field.type === 'number'" :id="id" v-model="number" type="number" :min="field.min" :max="field.max" :required="field.required" :aria-describedby="field.help ? hint : undefined">
        <input v-else-if="field.type === 'time'" :id="id" v-model="model" type="time" :required="field.required" :aria-describedby="field.help ? hint : undefined">
        <textarea v-else-if="field.type === 'textarea'" :id="id" v-model="model" rows="4" :required="field.required" :aria-describedby="field.help ? hint : undefined" />
        <input v-else :id="id" v-model="model" type="text" :required="field.required" :aria-describedby="field.help ? hint : undefined">
        <small v-if="field.help" :id="hint" class="cx-hint">{{ t(field.help) }}</small>
    </div>
</template>

<style>
.wb-field { display: grid; gap: .3rem; }
.wb-field input[type="text"], .wb-field input[type="number"], .wb-field input[type="time"], .wb-field select, .wb-field textarea { min-height: 2.5rem; width: 100%; }
.wb-fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
.wb-fieldset legend { padding: 0; font-size: .84rem; font-weight: 560; margin-bottom: .3rem; }
.wb-fieldset .cx-check { min-height: 2rem; align-items: center; }
.wb-req { color: var(--cx-fail); }
</style>
