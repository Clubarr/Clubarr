<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ action: { type: Object, required: true } });
const form = useForm(Object.fromEntries(props.action.fields.map(field => [field.name, ''])));

function submit() {
    form.post(props.action.url, { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <form class="plugin-action" @submit.prevent="submit">
        <label v-for="field in action.fields" :key="field.name">
            <span>{{ field.label }}</span>
            <input v-model="form[field.name]" type="text" :required="field.required" maxlength="2000"
                :aria-invalid="Boolean(form.errors[field.name])" :disabled="form.processing">
            <span v-if="form.errors[field.name]" role="alert">{{ form.errors[field.name] }}</span>
        </label>
        <button type="submit" :disabled="form.processing">{{ action.label }}</button>
    </form>
</template>

<style scoped>
.plugin-action { display: grid; gap: .75rem; margin-top: 1rem; max-width: 40rem; }
label { display: grid; gap: .4rem; }
input, button { font: inherit; color: inherit; background: transparent; border: 1px solid currentColor; border-radius: .5rem; padding: .6rem; }
button { justify-self: start; cursor: pointer; }
button:disabled { opacity: .6; cursor: default; }
</style>
