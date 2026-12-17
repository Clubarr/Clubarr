<script setup>
import { fieldRows } from '../../theme/geometry.js';
defineProps({ fields: Array, form: Object, disabled: Boolean });

function describedBy(field, errors) {
    return [field.help ? field.id + '-help' : '', errors[field.id] ? field.id + '-error' : ''].filter(Boolean).join(' ') || undefined;
}
</script>

<template>
    <div v-for="field in fields" :key="field.id" class="cx-field cx-setting-field">
        <label v-if="field.type === 'checkbox'" class="cx-check">
            <input :id="field.id" v-model="form[field.id]" type="checkbox" :disabled="disabled"
                :aria-invalid="!!form.errors[field.id]" :aria-describedby="describedBy(field, form.errors)">
            <span>{{ field.label }}</span>
        </label>
        <template v-else>
            <label :for="field.id">{{ field.label }}</label>
            <textarea v-if="field.type === 'textarea'" :id="field.id" v-model="form[field.id]" :rows="fieldRows" :maxlength="field.max"
                :disabled="disabled" :placeholder="field.placeholder" :aria-invalid="!!form.errors[field.id]"
                :aria-describedby="describedBy(field, form.errors)"></textarea>
            <select v-else-if="field.type === 'select' || field.type === 'multiselect'" :id="field.id" v-model="form[field.id]"
                :multiple="field.type === 'multiselect'" :disabled="disabled" :aria-invalid="!!form.errors[field.id]"
                :aria-describedby="describedBy(field, form.errors)">
                <option v-if="field.type === 'select'" value="">—</option>
                <option v-for="(label, value) in field.options" :key="value" :value="String(value)">{{ label }}</option>
            </select>
            <input v-else :id="field.id" v-model="form[field.id]"
                :type="field.secret ? 'password' : field.type || 'text'" :maxlength="field.type === 'number' ? undefined : field.max"
                :min="field.type === 'number' ? 0 : undefined" :max="field.type === 'number' ? field.max : undefined"
                :autocomplete="field.secret ? 'new-password' : undefined" :disabled="disabled"
                :placeholder="field.stored ? 'Leave empty to keep the current value' : field.placeholder"
                :aria-invalid="!!form.errors[field.id]" :aria-describedby="describedBy(field, form.errors)">
        </template>
        <small v-if="field.help" :id="field.id + '-help'" class="cx-hint">{{ field.help }}</small>
        <small v-if="form.errors[field.id]" :id="field.id + '-error'" class="cx-error">{{ form.errors[field.id] }}</small>
    </div>
</template>
