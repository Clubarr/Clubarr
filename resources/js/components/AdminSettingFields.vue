<script setup>
defineProps({ fields: Array, form: Object, disabled: Boolean });
</script>

<template>
    <label v-for="field in fields" :key="field.id">
        {{ field.label }}
        <input v-model="form[field.id]" :type="field.secret ? 'password' : 'text'" :maxlength="field.max"
            :autocomplete="field.secret ? 'new-password' : undefined" :disabled="disabled"
            :placeholder="field.stored ? 'Leave empty to keep the current value' : undefined"
            :aria-invalid="!!form.errors[field.id]" :aria-describedby="form.errors[field.id] ? field.id + '-error' : undefined">
        <small v-if="form.errors[field.id]" :id="field.id + '-error'" class="errors">{{ form.errors[field.id] }}</small>
    </label>
</template>
