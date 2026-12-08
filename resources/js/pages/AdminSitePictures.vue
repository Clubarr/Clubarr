<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, records: Object,
    search: String, uploadUrl: String, listUrl: String });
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
        <PageHeader eyebrow="Website" title="Pictures" description="Manage pictures used on your public pages and backgrounds."><button type="button" class="cx-btn is-primary" @click="uploader.showModal()">Upload picture</button></PageHeader>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <Notice />
        <Panel title="Find pictures"><form class="cx-settings-fields" @submit.prevent="router.get(listUrl, { search: term || undefined }, { preserveState: true, replace: true })">
            <label class="cx-field">Picture name<input v-model.trim="term" type="search" maxlength="100"></label>
            <button class="cx-btn">Search pictures</button>
        </form></Panel>
        <EmptyState v-if="!records.data.length" title="No matching pictures" text="Upload a picture or change the search." />
        <div v-else class="pictures">
            <Panel v-for="entry in records.data" :key="entry.id" tag="article" :title="entry.name">
                <div class="cx-settings-fields">
                <img :src="entry.publicUrl" :alt="entry.name" loading="lazy">
                <p class="cx-hint">{{ entry.width }} × {{ entry.height }}</p>
                <div class="picture-address"><input :value="'/site-images/' + entry.key" :aria-label="'Address for ' + entry.name" readonly @focus="$event.target.select()"><button type="button" class="cx-btn" @click="copy(entry, $event)">{{ copied === entry.id ? 'Copied' : 'Copy address' }}</button></div>
                <div class="cx-actions"><button type="button" class="cx-btn" @click="edit(entry)">Rename</button><button type="button" class="cx-btn" :disabled="removal.processing" @click="remove(entry)">Delete</button></div>
                </div>
            </Panel>
        </div>
        <PortalPagination :records="records" label="Picture pages" />
        <dialog ref="uploader" class="cx-dialog cx-settings-dialog" aria-labelledby="picture-upload">
            <form class="cx-dialog-body cx-settings-fields" @submit.prevent="add">
                <h2 id="picture-upload">Upload picture</h2>
                <label class="cx-field">Picture file<input name="file" type="file" accept="image/png,image/jpeg,image/webp" required></label>
                <label class="cx-field">Name (optional)<input v-model.trim="upload.name" maxlength="100"></label>
                <p class="cx-hint">PNG, JPEG or WebP up to 2 MB. Uploaded pictures have public addresses.</p>
                <ul v-if="upload.hasErrors" class="cx-error" role="alert"><li v-for="(error, name) in upload.errors" :key="name">{{ error }}</li></ul>
                <div class="cx-actions"><button type="button" class="cx-btn" @click="uploader.close()">Cancel</button><button class="cx-btn is-primary" :disabled="upload.processing">Upload</button></div>
            </form>
        </dialog>
        <dialog ref="editor" class="cx-dialog cx-settings-dialog" aria-labelledby="picture-rename">
            <form v-if="image" class="cx-dialog-body cx-settings-fields" @submit.prevent="rename.post(image.url, { onSuccess: () => editor.close() })">
                <h2 id="picture-rename">Rename picture</h2>
                <label class="cx-field">Name<input v-model.trim="rename.name" required maxlength="100"></label>
                <p v-if="rename.errors.name" class="cx-error" role="alert">{{ rename.errors.name }}</p>
                <div class="cx-actions"><button type="button" class="cx-btn" @click="editor.close()">Cancel</button><button class="cx-btn is-primary" :disabled="rename.processing">Save name</button></div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.pictures { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; }
.pictures article { min-width: 0; overflow-wrap: anywhere; }
.pictures img { width: 100%; aspect-ratio: 16 / 9; object-fit: contain; background: var(--cx-surface-2); border-radius: .65rem; }
.pictures h2, .pictures p { margin: 0; }
.picture-address { display: grid; gap: .25rem; }
</style>
