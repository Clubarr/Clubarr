<script setup>
import { Deferred, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, Clapperboard, Search, SearchX, Server, Tv } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, query: String, canSearch: Boolean, matches: Object });
const search = ref(props.query);
watch(() => props.query, query => { search.value = query; });
</script>

<template>
    <AppShell :title="t('Find titles')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('Where can I watch it?') }}</h1>
                <p>{{ t('Search the libraries you have access to and jump straight to a title.') }}</p>
            </div>
        </header>

        <MxEmpty v-if="!canSearch" :icon="Server" :title="t('Server access needed')" :body="t('Set up access to a media server to search its libraries.')">
            <Link class="mx-btn mx-btn-primary" :href="urls.access">{{ t('My access') }} <ArrowUpRight :size="16" aria-hidden="true" /></Link>
        </MxEmpty>
        <template v-else>
            <form class="mx-card lib-form" role="search" :action="urls.find" @submit.prevent="router.get(urls.find, { q: search.trim() })">
                <label class="mx-field" for="library-query"><span>{{ t('Film or series title') }}</span></label>
                <div class="lib-row">
                    <input id="library-query" v-model="search" class="mx-input" type="search" name="q" minlength="2" maxlength="100" required>
                    <button class="mx-btn mx-btn-primary"><Search :size="17" aria-hidden="true" />{{ t('Search') }}</button>
                </div>
            </form>
            <Deferred v-if="Array.from(query).length >= 2" data="matches">
                <template #fallback><MxSkeleton :lines="4" :label="t('Searching your libraries…')" /></template>
                <MxSection v-if="matches" id="library-results" :title="t('Results for “:query”', { query })">
                    <MxNotice v-if="matches.unchecked.length" tone="info" :title="t('Search these libraries directly on their servers.')">
                        <div class="lib-links">
                            <a v-for="server in matches.unchecked" :key="server.id" class="mx-btn mx-btn-small" :href="server.watch" target="_blank" rel="noopener noreferrer">
                                {{ t('Open :name', { name: server.name }) }} <ArrowUpRight :size="16" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span>
                            </a>
                        </div>
                    </MxNotice>
                    <MxEmpty v-if="!matches.groups.length && matches.checked" :icon="SearchX" :title="t('No matching titles in the libraries Clubarr could check.')" :body="t('Check the spelling, or ask for it as a request.')" />
                    <MxEmpty v-else-if="!matches.checked && !matches.unchecked.length" :icon="SearchX" :title="t('Clubarr couldn’t check any libraries for this search.')" />
                    <div class="mx-grid lib-groups" style="--mx-col: 24rem">
                        <section v-for="group in matches.groups" :key="group.id" class="mx-card lib-group" :aria-labelledby="`lib-group-${group.id}`">
                            <h3 :id="`lib-group-${group.id}`">{{ group.name }}</h3>
                            <ul class="mx-list">
                                <li v-for="item in group.items" :key="item.id">
                                    <component :is="item.type === 'movie' ? Clapperboard : Tv" :size="20" class="lib-icon" aria-hidden="true" />
                                    <div class="mx-list-main"><strong class="lib-title">{{ item.title }}</strong><span class="mx-muted mx-small">{{ item.type === 'movie' ? t('Film') : t('Series') }}<template v-if="item.year"> · {{ item.year }}</template></span></div>
                                    <a class="mx-btn mx-btn-small lib-open" :href="item.watch" target="_blank" rel="noopener noreferrer">{{ t('Open :name', { name: group.name }) }} <ArrowUpRight :size="16" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span></a>
                                </li>
                            </ul>
                        </section>
                    </div>
                    <div v-if="urls.requests"><Link class="mx-btn" :href="urls.requests + '?search=' + encodeURIComponent(query)">
                        {{ matches.groups.length ? t('Request on another server') : t('Search the request catalogue') }} <ArrowUpRight :size="16" aria-hidden="true" />
                    </Link></div>
                </MxSection>
            </Deferred>
        </template>
    </AppShell>
</template>

<style scoped>
.lib-form { display: grid; gap: .6rem; }
.lib-row { display: flex; flex-wrap: wrap; gap: .6rem; max-width: 40rem; }
.lib-row .mx-input { flex: 1 1 14rem; min-width: 0; }
.lib-links { display: flex; flex-wrap: wrap; gap: .5rem; }
.lib-links .mx-btn-small, .lib-open { min-height: 2.75rem; white-space: normal; }
.lib-group { display: grid; gap: .5rem; align-content: start; }
.lib-group .mx-list > li { flex-wrap: wrap; }
.lib-icon { flex: none; color: var(--mx-accent-text); }
.lib-title { overflow-wrap: anywhere; }
</style>
