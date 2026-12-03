<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, records: Object,
    search: String, uploadUrl: String, listUrl: String });
const page = usePage();
const term = ref(props.search);
const editor = ref(null);
const uploader = ref(null);
const image = ref(null);
const copied = ref(null);
const upload = useForm({ name: '', file: null });
const rename = useForm({ name: '' });
const removal = useForm({});
watch(() => props.search, value => { term.value = value; });

function add(event) {
    const input = event.currentTarget.elements.file;
    upload.file = input.files[0] ?? null;
    upload.post(props.uploadUrl, {
        forceFormData: true,
        onSuccess: () => { input.value = ''; upload.reset(); uploader.value.close(); },
    });
}

function edit(entry) {
    image.value = entry;
    rename.name = entry.name;
    rename.clearErrors();
    editor.value.showModal();
}

function remove(entry) {
    if (window.confirm('Delete this picture from the library and any pages that use its address?')) removal.delete(entry.url);
}

async function copy(entry, event) {
    const input = event.currentTarget.parentElement.querySelector('input');
    try {
        await navigator.clipboard.writeText('/site-images/' + entry.key);
        copied.value = entry.id;
    } catch {
        input.select();
    }
}
</script>

<template>
    <AppShell title="Pictures" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Pictures</h1><button type="button" class="button primary" @click="uploader.showModal()">Upload picture</button></header>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <form class="surface section settings-form" @submit.prevent="router.get(listUrl, { search: term || undefined }, { preserveState: true, replace: true })">
            <label>Picture name<input v-model.trim="term" type="search" maxlength="100"></label>
            <button class="button secondary">Search pictures</button>
        </form>
        <p v-if="!records.data.length" class="muted">No matching pictures.</p>
        <div v-else class="pictures">
            <article v-for="entry in records.data" :key="entry.id" class="surface section member-card">
                <img :src="entry.publicUrl" :alt="entry.name" loading="lazy">
                <h2>{{ entry.name }}</h2>
                <p class="muted">{{ entry.width }} × {{ entry.height }}</p>
                <div class="picture-address"><input :value="'/site-images/' + entry.key" :aria-label="'Address for ' + entry.name" readonly @focus="$event.target.select()"><button type="button" class="button secondary" @click="copy(entry, $event)">{{ copied === entry.id ? 'Copied' : 'Copy address' }}</button></div>
                <div class="row-actions"><button type="button" class="button secondary" @click="edit(entry)">Rename</button><button type="button" class="button secondary" :disabled="removal.processing" @click="remove(entry)">Delete</button></div>
            </article>
        </div>
        <PortalPagination :records="records" label="Picture pages" />
        <dialog ref="uploader" class="surface editor" aria-labelledby="picture-upload">
            <form @submit.prevent="add">
                <h2 id="picture-upload">Upload picture</h2>
                <label>Picture file<input name="file" type="file" accept="image/png,image/jpeg,image/webp" required></label>
                <label>Name (optional)<input v-model.trim="upload.name" maxlength="100"></label>
                <p class="muted">PNG, JPEG or WebP up to 2 MB. Uploaded pictures have public addresses.</p>
                <ul v-if="upload.hasErrors" class="errors" role="alert"><li v-for="(error, name) in upload.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="uploader.close()">Cancel</button><button class="button primary" :disabled="upload.processing">Upload</button></div>
            </form>
        </dialog>
        <dialog ref="editor" class="surface editor" aria-labelledby="picture-rename">
            <form v-if="image" @submit.prevent="rename.post(image.url, { onSuccess: () => editor.close() })">
                <h2 id="picture-rename">Rename picture</h2>
                <label>Name<input v-model.trim="rename.name" required maxlength="100"></label>
                <p v-if="rename.errors.name" class="errors" role="alert">{{ rename.errors.name }}</p>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="editor.close()">Cancel</button><button class="button primary" :disabled="rename.processing">Save name</button></div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.pictures { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; }
.pictures article { min-width: 0; overflow-wrap: anywhere; }
.pictures img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .65rem; }
.pictures h2, .pictures p { margin: 0; }
.picture-address { display: grid; gap: .25rem; }
</style>
