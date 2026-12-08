<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { shallowRef, watch } from 'vue';
import AdminBackup from '../components/AdminBackup.vue';
import AdminSectionNav from '../components/AdminSectionNav.vue';
import AdminSettingFields from '../components/AdminSettingFields.vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import SettingsActions from '../components/admin/SettingsActions.vue';

const props = defineProps({ automationUrl: String, site: Object, viewer: Object, urls: Object, current: String, tab: String, title: String, tabs: Array,
    groups: Array, backup: Object, saveUrl: String, packages: Array, templates: Object, appearanceUrl: String, frontPageUrl: String });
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
        <PageHeader eyebrow="System" title="Settings" :description="title" />
        <AdminSectionNav :links="tabs" :current="tab" label="Settings sections" />
        <Notice />
        <p v-if="tab === 'automation' || tab === 'waitlist'"><Link class="cx-link" :href="automationUrl">Open Automation for server rules, the inactivity preview and waiting list controls</Link></p>
        <AdminBackup v-if="tab === 'backup'" :backup="backup" />
        <form v-else class="cx-settings-layout" @submit.prevent="save">
            <Panel v-for="group in groups" :key="group.title" :title="group.title" :description="group.help">
                <div class="cx-settings-fields">
                    <AdminSettingFields :fields="group.fields" :form="form" :disabled="form.processing" />
                    <div v-if="tab === 'general'" class="cx-actions">
                        <Link class="cx-link" :href="appearanceUrl">Appearance</Link>
                        <Link class="cx-link" :href="frontPageUrl">Front page</Link>
                    </div>
                </div>
            </Panel>
            <Panel v-if="tab === 'invites'" title="Choices for applicants" description="By default, applicants choose from all active servers. Add choices to offer access packages with specific servers, libraries and limits.">
                <div class="cx-settings-fields">
                    <fieldset v-for="(row, index) in form.apply_packages" :key="index" class="cx-settings-fields">
                        <legend>{{ row.label || 'Application choice' }}</legend>
                        <label class="cx-field">Name <input v-model="row.label" required maxlength="80"></label>
                        <label class="cx-field">Template
                            <select v-model="row.template_id" required>
                                <option value="">Choose a template</option>
                                <option v-for="(name, id) in templates" :key="id" :value="String(id)">{{ name }}</option>
                            </select>
                        </label>
                        <label class="cx-field">Description <input v-model="row.description" maxlength="300"></label>
                        <div class="cx-actions">
                            <button class="cx-btn" type="button" :disabled="index === 0" @click="move(index, -1)">Move up</button>
                            <button class="cx-btn" type="button" :disabled="index === form.apply_packages.length - 1" @click="move(index, 1)">Move down</button>
                            <button class="cx-btn" type="button" @click="form.apply_packages.splice(index, 1)">Remove</button>
                        </div>
                    </fieldset>
                    <button class="cx-btn" type="button" :disabled="form.apply_packages.length >= 10 || !Object.keys(templates).length"
                        @click="form.apply_packages.push({ label: '', template_id: '', description: '' })">Add a choice</button>
                </div>
            </Panel>
            <SettingsActions :processing="form.processing" :errors="form.errors" />
        </form>
    </AppShell>
</template>


