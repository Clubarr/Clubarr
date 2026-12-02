<script setup>
import { Deferred, router, useForm, usePage } from '@inertiajs/vue3';
import { Clapperboard, Search, Sparkles } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, search: String,
    catalog: Object, history: Array, remaining: Number, canSubmit: Boolean, submitUrl: String,
});
const page = usePage();
const query = ref(props.search);
const searching = ref(false);
const form = useForm({ type: '', tmdb: 0, search: '' });
const error = computed(() => form.errors.request ?? form.errors.tmdb ?? form.errors.type);
const states = {
    available: 'On the server', partial: 'Partly available', processing: 'Coming',
    requested: 'Requested', pending: 'Awaiting approval', approved: 'Coming', declined: 'Declined',
};

watch(() => props.search, value => { query.value = value; });

function searchCatalog() {
    const search = query.value.trim();
    router.get(props.urls.requests, search ? { search } : {}, {
        preserveState: true,
        replace: true,
        onStart: () => { searching.value = true; },
        onFinish: () => { searching.value = false; },
    });
}

function requestTitle(title) {
    form.type = title.type;
    form.tmdb = title.tmdb;
    form.search = props.search;
    form.post(props.submitUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Requests" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><h1>Requests</h1><p class="muted request-intro">Find a film or series and see where your requests stand.</p></div>
        </header>
        <section class="surface section" aria-labelledby="catalog-heading">
            <h2 id="catalog-heading"><Search :size="19" /> Search the catalogue</h2>
            <form class="inline search" @submit.prevent="searchCatalog">
                <label class="sr-only" for="catalog-query">Title</label>
                <input id="catalog-query" v-model="query" type="search" maxlength="100" placeholder="Film or series title">
                <button class="button primary" :disabled="searching">Search</button>
            </form>
            <p class="muted">
                {{ !canSubmit ? 'An active membership is required to send requests.' :
                    remaining === null ? 'Unlimited requests.' : `${remaining} requests left this week.` }}
            </p>
            <p v-if="page.flash.requestCreated" class="request-message" role="status">{{ page.flash.requestCreated }}</p>
            <p v-if="error" class="request-message request-error" role="alert">{{ error }}</p>
        </section>

        <section v-if="search" class="surface section" aria-labelledby="results-heading">
            <h2 id="results-heading">Results for “{{ search }}”</h2>
            <Deferred data="catalog">
                <template #fallback><p class="muted" role="status">Searching…</p></template>
                <p v-if="catalog.error" class="request-error" role="alert">{{ catalog.error }}</p>
                <p v-else-if="!catalog.results.length" class="muted">No matching titles.</p>
                <div v-else class="catalog-grid">
                    <article v-for="title in catalog.results" :key="`${title.type}-${title.tmdb}`" class="catalog-card">
                        <div class="catalog-poster">
                            <Clapperboard :size="24" aria-hidden="true" />
                            <img v-if="title.poster" :src="title.poster" alt="" loading="lazy"
                                @error="$event.target.hidden = true">
                        </div>
                        <div><h3>{{ title.title }}</h3>
                            <p class="muted">{{ title.type === 'tv' ? 'Series' : 'Film' }}<template v-if="title.year"> · {{ title.year }}</template></p>
                        </div>
                        <span v-if="title.state !== 'none'" class="pill" :class="{ good: title.state === 'available' }">{{ states[title.state] }}</span>
                        <button v-else-if="canSubmit && remaining !== 0" class="button secondary" :disabled="form.processing"
                            :aria-label="`Request ${title.title}`" @click="requestTitle(title)">Request</button>
                    </article>
                </div>
            </Deferred>
        </section>

        <section class="surface section" aria-labelledby="history-heading">
            <h2 id="history-heading"><Sparkles :size="19" /> My requests</h2>
            <Deferred data="history">
                <template #fallback><p class="muted" role="status">Loading requests…</p></template>
                <ul v-if="history.length" class="lines">
                    <li v-for="entry in history" :key="`${entry.type}-${entry.tmdb}`">
                        <strong>{{ entry.title }}</strong>
                        <span class="pill" :class="{ good: entry.status === 'available', caution: entry.status === 'declined' }">{{ states[entry.status] ?? entry.status }}</span>
                    </li>
                </ul>
                <p v-else class="muted">Your submitted requests will appear here.</p>
            </Deferred>
        </section>
    </AppShell>
</template>
