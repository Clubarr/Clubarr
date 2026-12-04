<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import AdminSupportNav from '../components/AdminSupportNav.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, records: Object,
    sections: Array, search: String, filter: String, servers: Array, startDefault: String, endDefault: String, saveUrl: String });
const page = usePage();
const section = computed(() => props.sections.find(item => item.key === props.current));
const posts = computed(() => props.current === 'club-moderation');
const nights = computed(() => props.current === 'movie-nights');
const term = ref(props.search ?? '');
const filter = ref(props.filter ?? '');
watch(() => props.search, value => { term.value = value ?? ''; });
watch(() => props.filter, value => { filter.value = value ?? ''; });

const movie = useForm({ title: '', starts_at: '', media_server_id: '', note: '' });
const challenge = useForm({ title: '', starts_at: '', ends_at: '', metric: 'movies', target: 10, note: '' });
const form = computed(() => nights.value ? movie : challenge);
const tools = useForm({ keep: false });
const removal = useForm({});
const selected = ref(null);
const editor = ref(null);
const resultsDialog = ref(null);
const result = ref(null);
const resultError = ref(false);
let resultRequest;

function search() {
    router.get(section.value.url, { search: term.value || undefined, filter: filter.value || undefined }, { preserveState: true, replace: true });
}

function edit(record = null) {
    selected.value = record;
    form.value.resetAndClearErrors();
    if (record) {
        for (const key of Object.keys(form.value.data())) form.value[key] = record[key] ?? '';
    } else if (!nights.value) {
        challenge.starts_at = props.startDefault;
        challenge.ends_at = props.endDefault;
    }
    editor.value.showModal();
}

function save() {
    form.value.post(selected.value?.url ?? props.saveUrl, { preserveScroll: true, onSuccess: () => editor.value.close() });
}

function moderate(record, keep) {
    tools.keep = keep;
    tools.post(record.url, { preserveScroll: true });
}

function remove(record) {
    const name = posts.value ? (record.comment ? 'comment' : 'post and its comments') : nights.value ? 'movie night' : 'challenge';
    if (window.confirm('Delete this '+name+'?')) removal.delete(record.url, { preserveScroll: true });
}

async function results(record) {
    resultRequest?.abort();
    resultRequest = new AbortController();
    const { signal } = resultRequest;
    selected.value = record;
    result.value = null;
    resultError.value = false;
    resultsDialog.value.showModal();
    try {
        const response = await fetch(record.resultsUrl, { headers: { Accept: 'application/json' }, signal });
        if (!response.ok) throw new Error('Results unavailable');
        const data = await response.json();
        if (!signal.aborted) result.value = data;
    } catch {
        if (!signal.aborted) resultError.value = true;
    }
}
</script>

<template>
    <AppShell :title="section.label" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <AdminSupportNav v-if="posts" :urls="urls" :current="current" />
        <header class="page-header">
            <h1>{{ section.label }}</h1>
            <button v-if="!posts" type="button" class="button primary" @click="edit()">{{ nights ? 'Plan a movie night' : 'New challenge' }}</button>
        </header>
        <nav class="row-actions" aria-label="Community administration">
            <Link v-for="item in sections" :key="item.key" :href="item.url" class="button" :class="item.key === current ? 'primary' : 'secondary'"
                :aria-current="item.key === current ? 'page' : undefined">{{ item.label }}</Link>
        </nav>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <form v-if="posts" class="settings-form" @submit.prevent="search">
                <div class="form-grid">
                    <label>Post or comment<input v-model.trim="term" type="search" maxlength="150"></label>
                    <label>Show<select v-model="filter" aria-label="Show posts" @change="search"><option value="">All posts</option><option value="reported">Reported</option><option value="hidden">Hidden</option></select></label>
                </div>
                <button class="button secondary">Search</button>
            </form>
            <p v-if="!records.data.length" class="muted">{{ posts ? 'No matching posts.' : nights ? 'No movie nights.' : 'No challenges.' }}</p>
            <article v-for="record in records.data" :key="record.id" class="community-row">
                <div class="entry">
                    <h2>{{ posts ? record.who : record.title }}</h2>
                    <template v-if="posts">
                        <p class="muted">{{ record.comment ? 'Comment' : 'Post' }} · {{ record.time }}</p>
                        <p class="body">{{ record.body }}</p>
                    </template>
                    <template v-else>
                        <p class="muted">{{ record.startLabel }}<template v-if="!nights"> – {{ record.endLabel }}</template></p>
                        <p class="muted" v-if="nights">{{ record.server ?? 'Everyone' }} · {{ record.attendees_count }} coming</p>
                        <p class="muted" v-else>Goal {{ record.target }} {{ record.unit }}</p>
                        <p v-if="record.note" class="body">{{ record.note }}</p>
                    </template>
                </div>
                <div class="row-actions">
                    <template v-if="posts">
                        <span class="pill">{{ record.hidden ? 'Hidden' : 'Visible' }}</span>
                        <span v-if="record.reports" class="pill">{{ record.reports }} reports</span>
                        <button v-if="record.hidden || record.reports" type="button" class="button secondary" :disabled="tools.processing" @click="moderate(record, true)">Keep</button>
                        <button v-if="!record.hidden" type="button" class="button secondary" :disabled="tools.processing" @click="moderate(record, false)">Hide</button>
                    </template>
                    <template v-else>
                        <button v-if="record.resultsUrl" type="button" class="button secondary" @click="results(record)">Results</button>
                        <button type="button" class="button secondary" @click="edit(record)">Edit</button>
                    </template>
                    <button type="button" class="button secondary" :disabled="removal.processing" @click="remove(record)">Delete</button>
                </div>
            </article>
            <PortalPagination :records="records" :label="section.label + ' pages'" />
        </section>
        <dialog v-if="!posts" ref="editor" class="surface editor" aria-labelledby="community-editor">
            <form @submit.prevent="save">
                <h2 id="community-editor">{{ selected ? 'Edit' : 'New' }} {{ nights ? 'movie night' : 'challenge' }}</h2>
                <label>Title<input v-model.trim="form.title" maxlength="120" required></label>
                <div class="form-grid">
                    <label>Starts<input v-model="form.starts_at" type="datetime-local" required></label>
                    <label v-if="nights">Audience<select v-model="movie.media_server_id" aria-label="Audience"><option value="">Everyone</option><option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label v-else>Ends<input v-model="challenge.ends_at" type="datetime-local" required></label>
                    <template v-if="!nights">
                        <label>What counts<select v-model="challenge.metric" aria-label="What counts"><option value="movies">Films watched</option><option value="episodes">Episodes watched</option><option value="hours">Hours watched</option></select></label>
                        <label>Goal<input v-model.number="challenge.target" type="number" min="1" max="10000" required></label>
                    </template>
                </div>
                <label>Note (optional)<textarea v-model.trim="form.note" maxlength="1000" rows="3"></textarea></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="editor.close()">Cancel</button><button type="submit" class="button primary" :disabled="form.processing">Save</button></div>
            </form>
        </dialog>
        <dialog v-if="!posts && !nights" ref="resultsDialog" class="surface editor" aria-labelledby="challenge-results" @close="resultRequest?.abort()">
            <h2 id="challenge-results">{{ selected?.title }} results</h2>
            <p v-if="resultError" role="alert">Could not load challenge results.</p>
            <template v-else-if="result">
                <p>{{ result.done }} reached the goal.</p>
                <ul v-if="result.rows.length" class="lines"><li v-for="row in result.rows" :key="row.id"><span>{{ row.name }}</span><strong>{{ row.progress }} {{ selected.unit }}</strong></li></ul>
                <p v-else class="muted">No progress recorded yet.</p>
            </template>
            <p v-else role="status">Loading results…</p>
            <div class="dialog-actions"><button type="button" class="button secondary" @click="resultsDialog.close()">Close</button></div>
        </dialog>
    </AppShell>
</template>

<style scoped>
.community-row { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .75rem 1rem; padding: 1rem 0; border-top: 1px solid var(--line); }
.entry { min-width: 0; overflow-wrap: anywhere; }
.entry h2 { font-size: 1rem; margin-bottom: .35rem; }
.entry p { margin: .25rem 0; }
.body { white-space: pre-wrap; }
.settings-form { margin-bottom: 1rem; }
</style>
