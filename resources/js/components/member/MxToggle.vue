<script setup>
// A switch that is a real checkbox underneath, so keyboards and screen readers know it.
defineProps({ modelValue: Boolean, label: { type: String, required: true }, hint: String, disabled: Boolean, hideLabel: Boolean });
defineEmits(['update:modelValue']);
</script>

<template>
    <label class="mx-toggle">
        <input type="checkbox" role="switch" :checked="modelValue" :disabled="disabled"
            @change="$emit('update:modelValue', $event.target.checked)">
        <span class="mx-toggle-track" aria-hidden="true" />
        <span :class="hideLabel ? 'mx-sr' : null">
            {{ label }}
            <span v-if="hint" class="mx-hint" style="display: block">{{ hint }}</span>
        </span>
    </label>
</template>
