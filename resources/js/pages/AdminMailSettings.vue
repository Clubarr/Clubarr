<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { shallowRef, watch } from 'vue';
import AdminSectionNav from '../components/AdminSectionNav.vue';
import AdminSettingFields from '../components/AdminSettingFields.vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, mailLinks: Array, groups: Array, saveUrl: String });
const page = usePage();
const form = shallowRef();
watch(() => props.current, () => {
    form.value = useForm({ action: 'save', ...Object.fromEntries(props.groups.flatMap(group => group.fields.map(field => [field.id, field.value]))) });
}, { immediate: true });

function save(action) {
    form.value.action = action;
    form.value.post(props.saveUrl, {
        preserveScroll: true,
        onSuccess: () => props.groups.flatMap(group => group.fields).filter(field => field.secret).forEach(field => { form.value[field.id] = ''; }),
    });
}
</script>

<template>
    <AppShell :title="current === 'mail' ? 'Mail settings' : 'Mail texts'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>{{ current === 'mail' ? 'Mail settings' : 'Mail texts' }}</h1>
        <AdminSectionNav :links="mailLinks" :current="current" label="Mail administration" />
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <p v-if="page.flash.problem" class="errors" role="alert">{{ page.flash.problem }}</p>
        <form class="settings-form" @submit.prevent="save('save')">
            <section v-for="group in groups" :key="group.title" class="surface section settings-form">
                <h2>{{ group.title }}</h2>
                <p class="muted">{{ group.help }}</p>
                <AdminSettingFields :fields="group.fields" :form="form" :disabled="form.processing" />
                <button v-if="group.action" class="button secondary" type="button" :disabled="form.processing" @click="save(group.action)">
                    {{ group.action === 'smtp' ? 'Save and send me a test mail' : 'Save and test mailbox' }}
                </button>
            </section>
            <button class="button primary" :disabled="form.processing">Save {{ current === 'mail' ? 'mail settings' : 'mail texts' }}</button>
        </form>
    </AppShell>
</template>

<style scoped>
.settings-form .section { margin-bottom: 0; }
</style>
