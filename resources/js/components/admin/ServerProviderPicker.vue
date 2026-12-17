<script setup>
import { Server } from '../../../theme/icons.js';
import { providerDetails } from '../../support/serverConnection.js';

defineProps({ types: { type: Object, required: true }, modelValue: String, disabled: Boolean });
const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div class="ms-provider-grid" role="group" aria-label="Media server provider">
        <button v-for="(label, type) in types" :key="type" type="button" class="ms-provider-choice" :class="['provider-' + type, { selected: modelValue === type }]" :aria-pressed="modelValue === type" :disabled="disabled" @click="emit('update:modelValue', type)">
            <span class="ms-provider-mark"><Server data-icon-role="entity" aria-hidden="true" /></span>
            <strong>{{ label }}</strong>
            <span>{{ providerDetails[type]?.access }}</span>
            <small>{{ providerDetails[type]?.credential }}</small>
        </button>
    </div>
</template>

<style scoped src="../../../theme/components/admin/ServerProviderPicker.css"></style>
