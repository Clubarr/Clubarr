<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { shallowRef, watch } from 'vue';
import AdminBackup from '../components/AdminBackup.vue';
import AdminSectionNav from '../components/AdminSectionNav.vue';
import AdminSettingFields from '../components/AdminSettingFields.vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ automationUrl: String, site: Object, viewer: Object, urls: Object, current: String, tab: String, title: String, tabs: Array,
    groups: Array, backup: Object, saveUrl: String, packages: Array, templates: Object, appearanceUrl: String, frontPageUrl: String });
const page = usePage();
const form = shallowRef();
watch(() => props.tab, () => {
    const values = Object.fromEntries(props.groups.flatMap(group => group.fields.map(field => [field.id, field.value])));
    if (props.tab === 'invites') {
        values.apply_packages = props.packages.map(row => ({ ...row, template_id: String(row.template_id ?? '') }));
    }
    form.value = useForm(values);
}, { immediate: true });

function save() {
    form.value.post(props.saveUrl, {
        preserveScroll: true,
        onSuccess: () => {
            if ('oidc_client_secret' in form.value) form.value.oidc_client_secret = '';
        },
    });
}

function move(index, offset) {
    const rows = form.value.apply_packages;
    [rows[index], rows[index + offset]] = [rows[index + offset], rows[index]];
}
</script>

<template>
    <AppShell title="Settings" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>Settings</h1>
        <AdminSectionNav :links="tabs" :current="tab" label="Settings sections" />
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <p v-if="tab === 'automation' || tab === 'waitlist'"><Link class="text-link" :href="automationUrl">Open Automation for server rules, the inactivity preview and waiting list controls</Link></p>
        <AdminBackup v-if="tab === 'backup'" :backup="backup" />
        <form v-else class="settings-form settings-layout" @submit.prevent="save">
            <section v-for="group in groups" :key="group.title" class="surface section settings-form">
                <h2>{{ group.title }}</h2>
                <p v-if="group.help" class="muted">{{ group.help }}</p>
                <AdminSettingFields :fields="group.fields" :form="form" :disabled="form.processing" />
                <div v-if="tab === 'general'" class="inline">
                    <Link class="text-link" :href="appearanceUrl">Appearance</Link>
                    <Link class="text-link" :href="frontPageUrl">Front page</Link>
                </div>
            </section>
            <section v-if="tab === 'invites'" class="surface section settings-form">
                <h2>Choices for applicants</h2>
                <p class="muted">By default, applicants choose from all active servers. Add choices to offer access packages with specific servers, libraries and limits.</p>
                <fieldset v-for="(row, index) in form.apply_packages" :key="index" class="settings-form package">
                    <legend>{{ row.label || 'Application choice' }}</legend>
                    <label>Name <input v-model="row.label" required maxlength="80"></label>
                    <label>Template
                        <select v-model="row.template_id" required>
                            <option value="">Choose a template</option>
                            <option v-for="(name, id) in templates" :key="id" :value="String(id)">{{ name }}</option>
                        </select>
                    </label>
                    <label>Description <input v-model="row.description" maxlength="300"></label>
                    <div class="inline">
                        <button class="button secondary" type="button" :disabled="index === 0" @click="move(index, -1)">Move up</button>
                        <button class="button secondary" type="button" :disabled="index === form.apply_packages.length - 1" @click="move(index, 1)">Move down</button>
                        <button class="button secondary" type="button" @click="form.apply_packages.splice(index, 1)">Remove</button>
                    </div>
                </fieldset>
                <button class="button secondary" type="button" :disabled="form.apply_packages.length >= 10 || !Object.keys(templates).length"
                    @click="form.apply_packages.push({ label: '', template_id: '', description: '' })">Add a choice</button>
            </section>
            <ul v-if="form.hasErrors" class="errors settings-errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            <button class="button primary" :disabled="form.processing">Save settings</button>
        </form>
    </AppShell>
</template>

<style scoped>
.package { border: 1px solid var(--line); padding: .8rem; border-radius: .7rem; min-width: 0; }
.settings-form .section { margin-bottom: 0; }
.settings-layout { max-width: none; grid-template-columns: repeat(auto-fit, minmax(min(100%, 28rem), 1fr)); align-items: start; gap: 1rem; }
.settings-layout > .section { max-width: none; }
.settings-layout > :is(button, .settings-errors) { grid-column: 1 / -1; }
</style>
