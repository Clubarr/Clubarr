<script setup>
import { sitePageRows } from '../../theme/geometry.js';
import { useForm } from '@inertiajs/vue3';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import SettingsActions from '../components/admin/SettingsActions.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array,
    record: Object, saveUrl: String, publicUrl: String, removeUrl: String });
const form = useForm({ title: '', slug: '', body: '', published: false, in_menu: true, sort: 0, ...props.record });
const removal = useForm({});

function save() {
    form.transform(data => {
        if (props.record || data.slug) return data;
        const { slug, ...rest } = data;
        return rest;
    }).post(props.saveUrl);
}

function remove() {
    if (window.confirm('Permanently delete this page?')) removal.delete(props.removeUrl);
}
</script>

<template>
    <AppShell :title="record?.title ?? 'New page'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Website" :title="record?.title ?? 'New page'" description="Edit content, publication and menu visibility.">
            <a v-if="publicUrl" class="cx-btn" :href="publicUrl" target="_blank" rel="noopener">Open public page</a>
        </PageHeader>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <Notice />
        <Panel title="Page content"><form class="cx-settings-fields" @submit.prevent="save">
            <div class="cx-form-grid">
                <label class="cx-field">Title<input v-model.trim="form.title" maxlength="120" required></label>
                <label class="cx-field">Page address<input v-model.trim="form.slug" maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" :required="!!record" placeholder="Generated from the title"></label>
            </div>
            <label class="cx-field">Text (Markdown)<textarea v-model="form.body" :rows="sitePageRows" maxlength="50000" required></textarea></label>
            <label class="cx-check"><input v-model="form.published" type="checkbox"> Published</label>
            <label class="cx-check"><input v-model="form.in_menu" type="checkbox"> Show in public menu</label>
            <label class="cx-field">Menu order<input v-model.number="form.sort" type="number" min="0" max="1000" required></label>
            <SettingsActions label="Save page" :processing="form.processing" :disabled="removal.processing" :errors="form.errors">
                <button v-if="removeUrl" type="button" class="cx-btn" :disabled="removal.processing" @click="remove">Delete page</button>
            </SettingsActions>
        </form></Panel>
    </AppShell>
</template>
