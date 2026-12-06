<script setup>
// Tabs with the ARIA pattern: arrow keys, Home and End move between them.
const props = defineProps({ tabs: { type: Array, required: true }, modelValue: { type: String, required: true }, label: { type: String, required: true } });
const emit = defineEmits(['update:modelValue']);

function move(event, index) {
    const last = props.tabs.length - 1;
    const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: last }[event.key];
    if (next === undefined) return;
    event.preventDefault();
    const target = props.tabs[(next + props.tabs.length) % props.tabs.length];
    emit('update:modelValue', target.key);
    event.currentTarget.parentElement.querySelector(`#tab-${target.key}`)?.focus();
}
</script>

<template>
    <div class="mx-tabs" role="tablist" :aria-label="label">
        <button v-for="(tab, index) in tabs" :id="`tab-${tab.key}`" :key="tab.key" type="button" role="tab"
            :aria-selected="tab.key === modelValue ? 'true' : 'false'" :aria-controls="`panel-${tab.key}`" :tabindex="tab.key === modelValue ? 0 : -1"
            @click="emit('update:modelValue', tab.key)" @keydown="move($event, index)">{{ tab.label }}</button>
    </div>
</template>
