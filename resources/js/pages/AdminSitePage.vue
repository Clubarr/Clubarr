<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import AppShell from '../components/AppShell.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array,
    record: Object, saveUrl: String, publicUrl: String, removeUrl: String });
const page = usePage();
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
        <header class="page-header">
            <h1>{{ record?.title ?? 'New page' }}</h1>
            <a v-if="publicUrl" class="button secondary" :href="publicUrl" target="_blank" rel="noopener">Open public page</a>
        </header>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <form class="surface section settings-form" @submit.prevent="save">
            <div class="form-grid">
                <label>Title<input v-model.trim="form.title" maxlength="120" required></label>
                <label>Page address<input v-model.trim="form.slug" maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" :required="!!record" placeholder="Generated from the title"></label>
            </div>
            <label>Text (Markdown)<textarea v-model="form.body" rows="12" maxlength="50000" required></textarea></label>
            <label class="checkbox-label"><input v-model="form.published" type="checkbox"> Published</label>
            <label class="checkbox-label"><input v-model="form.in_menu" type="checkbox"> Show in public menu</label>
            <label>Menu order<input v-model.number="form.sort" type="number" min="0" max="1000" required></label>
            <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
            <div class="row-actions">
                <button class="button primary" :disabled="form.processing">Save page</button>
                <button v-if="removeUrl" type="button" class="button secondary" :disabled="removal.processing" @click="remove">Delete page</button>
            </div>
        </form>
    </AppShell>
</template>
