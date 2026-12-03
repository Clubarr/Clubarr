<script setup>
import { Deferred, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, query: String, canSearch: Boolean, matches: Object });
const search = ref(props.query);
watch(() => props.query, query => { search.value = query; });
</script>

<template>
    <AppShell title="Find titles" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Where can I watch it?</h1></header>
        <section v-if="!canSearch" class="surface section">
            <h2>Server access needed</h2>
            <p class="muted">Set up access to a media server to search its libraries.</p>
            <Link class="button secondary" :href="urls.access">My access <ArrowUpRight :size="16" /></Link>
        </section>
        <template v-else>
            <form class="surface section library-form" :action="urls.find" @submit.prevent="router.get(urls.find, { q: search.trim() })">
                <label for="library-query">Film or series title</label>
                <div>
                    <input id="library-query" v-model="search" type="search" name="q" minlength="2" maxlength="100" required>
                    <button class="button primary"><Search :size="17" /> Search</button>
                </div>
            </form>
            <Deferred v-if="Array.from(query).length >= 2" data="matches">
                <template #fallback><p class="muted" role="status">Searching your libraries…</p></template>
                <section v-if="matches" class="surface section" aria-labelledby="library-results">
                    <h2 id="library-results">Results for “{{ query }}”</h2>
                    <div v-if="matches.unchecked.length">
                        <p class="muted">Search these libraries directly on their servers.</p>
                        <div class="inline">
                            <a v-for="server in matches.unchecked" :key="server.id" class="text-link" :href="server.watch" target="_blank" rel="noopener noreferrer">
                                Open {{ server.name }} <ArrowUpRight :size="16" />
                            </a>
                        </div>
                    </div>
                    <p v-if="!matches.groups.length && matches.checked" class="muted">No matching titles in the libraries Clubarr could check.</p>
                    <p v-else-if="!matches.checked && !matches.unchecked.length" class="muted">Clubarr couldn’t check any libraries for this search.</p>
                    <section v-for="group in matches.groups" :key="group.id" class="library-group">
                        <h3>{{ group.name }}</h3>
                        <ul class="lines">
                            <li v-for="item in group.items" :key="item.id">
                                <div><strong>{{ item.title }}</strong><span>{{ item.type === 'movie' ? 'Film' : 'Series' }}<template v-if="item.year"> · {{ item.year }}</template></span></div>
                                <a class="button secondary" :href="item.watch" target="_blank" rel="noopener noreferrer">Open {{ group.name }} <ArrowUpRight :size="16" /></a>
                            </li>
                        </ul>
                    </section>
                    <Link v-if="urls.requests" class="button secondary library-request" :href="urls.requests + '?search=' + encodeURIComponent(query)">
                        {{ matches.groups.length ? 'Request on another server' : 'Search the request catalogue' }} <ArrowUpRight :size="16" />
                    </Link>
                </section>
            </Deferred>
        </template>
    </AppShell>
</template>

<style scoped>
.library-form label { margin-bottom: .65rem; }
.library-form > div { display: flex; flex-wrap: wrap; gap: .6rem; }
.library-form input { flex: 1 1 14rem; min-width: 0; }
.library-group { margin-top: 1rem; }
.library-group h3 { margin-bottom: .4rem; }
.library-group li { flex-wrap: wrap; gap: .6rem; }
.library-request { margin-top: 1rem; }
</style>
