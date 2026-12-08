<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, records: Object, servers: Array, defaults: Object, createUrl: String });
const page = usePage();
const editor = ref(null);
const form = useForm({ media_server_id: '', ...props.defaults, note: '', tell: true });
const removal = useForm({});

function plan() {
    if (form.processing) return;
    form.post(props.createUrl, { preserveScroll: true, onSuccess: () => { form.reset(); editor.value.close(); } });
}

function remove(entry) {
    if (!removal.processing && window.confirm('Remove this maintenance window?')) removal.delete(entry.removeUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Maintenance" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Maintenance</h1><button type="button" class="button primary" @click="editor.showModal()">Plan maintenance</button></header>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <p v-if="!records.data.length" class="muted">No maintenance windows.</p>
            <article v-for="entry in records.data" :key="entry.id" class="maintenance-row">
                <div class="entry">
                    <h2>{{ entry.window }}</h2>
                    <p v-if="entry.note">{{ entry.note }}</p>
                    <p class="muted">{{ entry.told ? 'Member announcement created' : 'No member announcement' }}</p>
                </div>
                <div class="row-actions"><span class="pill">{{ entry.status }}</span><button type="button" class="button secondary" :disabled="removal.processing" @click="remove(entry)">Remove</button></div>
            </article>
            <PortalPagination :records="records" label="Maintenance pages" />
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="maintenance-heading">
            <form @submit.prevent="plan">
                <h2 id="maintenance-heading">Plan maintenance</h2>
                <label>Media server<select v-model="form.media_server_id" aria-label="Media server"><option value="">All servers</option><option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                <div class="form-grid"><label>Starts<input v-model="form.starts_at" type="datetime-local" required></label><label>Ends<input v-model="form.ends_at" type="datetime-local" required></label></div>
                <label>Note (optional)<textarea v-model.trim="form.note" maxlength="500" rows="3"></textarea></label>
                <label class="checkbox-label"><input v-model="form.tell" type="checkbox"> Notify members and show a banner</label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="editor.close()">Cancel</button><button class="button primary" :disabled="form.processing">Save maintenance window</button></div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.maintenance-row { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .75rem 1rem; padding: 1rem 0; border-top: 1px solid var(--line); }
.entry { min-width: 0; overflow-wrap: anywhere; }
.entry h2 { font-size: 1rem; margin-bottom: .35rem; }
.entry p { margin: .25rem 0; }
</style>
