<script setup>
import { Link, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { onMounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import { focusFragment } from '../support/focusFragment.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, open: Array, decided: Array, storeUrl: String, catalogTypes: Array, lookupUrl: String, canRequest: Boolean });
const page = usePage();
const editor = ref(null);
const form = useForm({ title: '', note: '', catalog_key: null });
const query = ref('');
const type = ref(props.catalogTypes[0] ?? 'movie');
const choices = ref(null);
const chosen = ref(null);
const loading = ref(false);
const lookupError = ref('');
let lookupController;

async function lookup() {
    lookupController?.abort();
    lookupController = new AbortController();
    const { signal } = lookupController;
    loading.value = true;
    lookupError.value = '';
    choices.value = null;
    try {
        const url = new URL(props.lookupUrl);
        url.search = new URLSearchParams({ q: query.value.trim(), type: type.value });
        const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message);
        choices.value = data.results;
    } catch (error) {
        if (!signal.aborted) lookupError.value = error.message || 'The catalogue is unavailable.';
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}
function select(title) {
    chosen.value = title;
    form.catalog_key = title?.key ?? null;
    form.title = title?.title ?? '';
}
function clearLookup() {
    lookupController?.abort();
    choices.value = chosen.value = null;
    form.reset();
    query.value = lookupError.value = '';
    loading.value = false;
}
const vote = useForm({ on: false });

const polling = usePoll(30000, { only: ['open'] }, { autoStart: false });
onMounted(() => focusFragment(/^wish-\d+$/));
watch(() => props.open.some(wish => wish.request?.checking),
    active => active ? polling.start() : polling.stop(), { immediate: true });

function submit() {
    form.post(props.storeUrl, { onSuccess: () => { form.reset(); editor.value.close(); } });
}
function toggle(entry) {
    vote.on = !entry.voted;
    vote.post(entry.voteUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Wishes" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><h1>Wishes</h1><p class="muted">Suggest a title for the club to vote on.</p></div>
            <div class="row-actions">
                <Link v-if="canRequest" class="button secondary" :href="urls.requests">Make a request</Link>
                <button type="button" class="button primary" @click="editor.showModal()"><Plus :size="18" /> Wish for a title</button>
            </div>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <h2>Open wishes</h2>
            <ul v-if="open.length" class="lines">
                <li v-for="entry in open" :id="'wish-' + entry.id" :key="entry.id" tabindex="-1">
                    <div class="wish-title"><img v-if="entry.poster" :src="entry.poster" alt="" loading="lazy"><div><strong>{{ entry.title }}</strong><span v-if="entry.year">{{ entry.year }}</span><span v-if="entry.note">{{ entry.note }}</span>
                        <span v-if="entry.request">{{ entry.request.server }} · {{ entry.request.label }}<template v-if="entry.request.season"> · Season {{ entry.request.season }} · {{ entry.request.imported }}/{{ entry.request.total }} imported</template></span>
                    </div></div>
                    <span class="pill" :class="{ good: entry.voted }">{{ entry.votes }} {{ entry.votes === 1 ? 'vote' : 'votes' }}</span>
                    <div class="row-actions wish-actions">
                        <Link v-if="entry.requestUrl" class="button secondary" :href="entry.requestUrl">Request title</Link>
                        <button class="button secondary" type="button" :aria-pressed="entry.voted" :disabled="vote.processing" @click="toggle(entry)">
                            {{ entry.voted ? 'Remove vote' : 'Vote' }}
                        </button>
                    </div>
                </li>
            </ul>
            <p v-else class="muted">No wishes yet.</p>
        </section>
        <section v-if="decided.length" class="surface section">
            <h2>Recently decided</h2>
            <ul class="lines">
                <li v-for="entry in decided" :id="'wish-' + entry.id" :key="entry.id" tabindex="-1">
                    <div class="wish-title"><img v-if="entry.poster" :src="entry.poster" alt="" loading="lazy"><div><strong>{{ entry.title }}</strong><span v-if="entry.year">{{ entry.year }}</span><span v-if="entry.answer">{{ entry.answer }}</span><span v-if="entry.request">{{ entry.request.server }} · {{ entry.request.label }}</span></div></div>
                    <span class="pill" :class="{ good: entry.added }">{{ entry.status }}</span>
                </li>
            </ul>
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="wish-heading" @close="clearLookup">
            <form @submit.prevent="submit">
                <h2 id="wish-heading">Wish for a title</h2>
                <fieldset v-if="catalogTypes.length && !chosen" class="settings-form catalogue">
                    <legend>Find a title</legend>
                    <label v-if="catalogTypes.length > 1">Type <select v-model="type"><option value="movie">Film</option><option value="tv">Series</option></select></label>
                    <label>Search the catalogue<input v-model="query" type="search" maxlength="100" @keydown.enter.prevent="query.trim().length >= 2 && lookup()"></label>
                    <button class="button secondary" type="button" :disabled="loading || query.trim().length < 2" @click="lookup">{{ loading ? 'Searching…' : 'Search' }}</button>
                    <p v-if="lookupError" class="muted" role="status">{{ lookupError }}</p>
                    <p v-else-if="choices && !choices.length" class="muted">No matching titles.</p>
                    <ul v-if="choices?.length" class="lines">
                        <li v-for="title in choices" :key="title.key">
                            <button class="button secondary wish-title" type="button" @click="select(title)">
                                <img v-if="title.poster" :src="title.poster" alt="" loading="lazy">
                                <span>{{ title.title }}<template v-if="title.year"> · {{ title.year }}</template></span>
                            </button>
                        </li>
                    </ul>
                </fieldset>
                <div v-if="chosen" class="wish-title">
                    <img v-if="chosen.poster" :src="chosen.poster" alt="">
                    <strong>{{ chosen.title }}<template v-if="chosen.year"> · {{ chosen.year }}</template></strong>
                    <button type="button" class="button secondary" @click="select(null)">Change title</button>
                </div>
                <label v-else>{{ catalogTypes.length ? 'Or enter the title manually' : 'Film or series' }}<input v-model.trim="form.title" maxlength="150" required></label>
                <label>Note (optional)<textarea v-model.trim="form.note" maxlength="500" rows="2"></textarea></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="editor.close()">Cancel</button>
                    <Link v-if="chosen?.requestUrl" class="button secondary" :href="chosen.requestUrl">Request instead</Link>
                    <button class="button primary" :disabled="form.processing">Send wish</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.wish-title { display: flex; align-items: center; gap: .65rem; min-width: 0; overflow-wrap: anywhere; }
.wish-title img { width: clamp(2.8rem, 8vw, 4.2rem); aspect-ratio: 2 / 3; object-fit: cover; border-radius: .45rem; flex: none; }
.lines > li { flex-wrap: wrap; }
.lines > li .wish-actions { display: flex; flex: 0 1 auto; }
.catalogue { border: 1px solid var(--line); border-radius: .65rem; padding: .8rem; min-width: 0; }
.catalogue .lines { max-height: 15rem; overflow: auto; }
.catalogue .lines button { width: 100%; justify-content: flex-start; text-align: left; }
</style>
