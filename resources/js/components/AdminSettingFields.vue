<script setup>
defineProps({ fields: Array, form: Object, disabled: Boolean });
</script>

<template>
    <label v-for="field in fields" :key="field.id" :class="{ 'checkbox-label': field.type === 'checkbox' }">
        <input v-if="field.type === 'checkbox'" v-model="form[field.id]" type="checkbox" :disabled="disabled">
        <span>{{ field.label }}<small v-if="field.type === 'checkbox' && field.help" class="muted field-help">{{ field.help }}</small></span>
        <textarea v-if="field.type === 'textarea'" v-model="form[field.id]" rows="4" :maxlength="field.max"
            :disabled="disabled" :placeholder="field.placeholder" :aria-invalid="!!form.errors[field.id]"></textarea>
        <select v-else-if="field.type === 'select' || field.type === 'multiselect'" v-model="form[field.id]"
            :multiple="field.type === 'multiselect'" :disabled="disabled" :aria-invalid="!!form.errors[field.id]">
            <option v-if="field.type === 'select'" value="">—</option>
            <option v-for="(label, value) in field.options" :key="value" :value="String(value)">{{ label }}</option>
        </select>
        <input v-else-if="field.type !== 'checkbox'" v-model="form[field.id]"
            :type="field.secret ? 'password' : field.type || 'text'" :maxlength="field.type === 'number' ? undefined : field.max"
            :min="field.type === 'number' ? 0 : undefined" :max="field.type === 'number' ? field.max : undefined"
            :autocomplete="field.secret ? 'new-password' : undefined" :disabled="disabled"
            :placeholder="field.stored ? 'Leave empty to keep the current value' : field.placeholder"
            :aria-invalid="!!form.errors[field.id]" :aria-describedby="form.errors[field.id] ? field.id + '-error' : undefined">
        <small v-if="field.help && field.type !== 'checkbox'" class="muted">{{ field.help }}</small>
        <small v-if="form.errors[field.id]" :id="field.id + '-error'" class="errors">{{ form.errors[field.id] }}</small>
    </label>
</template>

<style scoped>
.field-help { display: block; }
</style>
