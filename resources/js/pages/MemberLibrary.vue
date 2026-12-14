<script setup>
import { Deferred, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, Clapperboard, Search, SearchX, Server, Tv } from '../../theme/icons.js';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import TitleRail from '../components/member/TitleRail.vue';
import { recommendationItems } from '../support/memberPortalV3.js';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, query: String, canSearch: Boolean, matches: Object, directServers: { type: Array, default: () => [] }, browse: Object });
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

        <MxEmpty v-if="!canSearch" compact :icon="Server" :title="t('Server access needed')" :body="t('Set up access to a media server to search its libraries.')">
            <Link class="mx-btn mx-btn-primary" :href="urls.access">{{ t('My access') }} <ArrowUpRight data-icon-role="action" aria-hidden="true" /></Link>
        </MxEmpty>
        <template v-else>
            <form class="mx-card lib-form" role="search" :action="urls.find" @submit.prevent="router.get(urls.find, { q: search.trim() })">
                <label class="mx-field" for="library-query"><span>{{ t('Film or series title') }}</span></label>
                <div class="lib-row">
                    <input id="library-query" v-model="search" class="mx-input" type="search" name="q" minlength="2" maxlength="100" required>
                    <button class="mx-btn mx-btn-primary"><Search data-icon-role="feedback" aria-hidden="true" />{{ t('Search') }}</button>
                </div>
            </form>
            <MxNotice v-if="!query && directServers.length" tone="info" :title="t('Search these libraries directly on their servers.')">
                <template #actions>
                    <a v-for="server in directServers" :key="server.id" class="mx-btn mx-btn-small" :href="server.watch" target="_blank" rel="noopener noreferrer">
                        {{ t('Open :name', { name: server.name }) }} <ArrowUpRight data-icon-role="action" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span>
                    </a>
                </template>
            </MxNotice>
            <Deferred v-if="!query" data="browse">
                <template #fallback><MxSkeleton :posters="4" /></template>
                <MxSection v-if="browse?.resume?.length" :title="t('Continue watching')">
                    <TitleRail :label="t('Continue watching')" :items="browse.resume" />
                </MxSection>
                <MxSection v-if="browse?.recent?.length" :title="t('Recently watched')">
                    <TitleRail :label="t('Recently watched')" :items="browse.recent" />
                </MxSection>
                <MxSection v-if="browse?.fresh?.length" :title="t('New on your servers')">
                    <TitleRail :label="t('New on your servers')" :items="recommendationItems(browse.fresh, urls.find)" />
                </MxSection>
            </Deferred>
            <Deferred v-if="Array.from(query).length >= 2" data="matches">
                <template #fallback><MxSkeleton :lines="4" :label="t('Searching your libraries…')" /></template>
                <MxSection v-if="matches" id="library-results" :title="t('Results for “:query”', { query })">
                    <MxNotice v-if="matches.unchecked.length" tone="info" :title="t('Search these libraries directly on their servers.')">
                        <div class="lib-links">
                            <a v-for="server in matches.unchecked" :key="server.id" class="mx-btn mx-btn-small" :href="server.watch" target="_blank" rel="noopener noreferrer">
                                {{ t('Open :name', { name: server.name }) }} <ArrowUpRight data-icon-role="action" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span>
                            </a>
                        </div>
                    </MxNotice>
                    <MxEmpty v-if="!matches.groups.length && matches.checked" :icon="SearchX" :title="t('No matching titles in the libraries Clubarr could check.')" :body="t('Check the spelling, or ask for it as a request.')" />
                    <MxEmpty v-else-if="!matches.checked && !matches.unchecked.length" :icon="SearchX" :title="t('Clubarr couldn’t check any libraries for this search.')" />
                    <div class="mx-grid lib-groups">
                        <section v-for="group in matches.groups" :key="group.id" class="mx-card lib-group" :aria-labelledby="`lib-group-${group.id}`">
                            <h3 :id="`lib-group-${group.id}`">{{ group.name }}</h3>
                            <ul class="mx-list">
                                <li v-for="item in group.items" :key="item.id">
                                    <component :is="item.type === 'movie' ? Clapperboard : Tv" data-icon-role="heading" class="lib-icon" aria-hidden="true" />
                                    <div class="mx-list-main"><strong class="lib-title">{{ item.title }}</strong><span class="mx-muted mx-small">{{ item.type === 'movie' ? t('Film') : t('Series') }}<template v-if="item.year"> · {{ item.year }}</template></span></div>
                                    <a class="mx-btn mx-btn-small lib-open" :href="item.watch" target="_blank" rel="noopener noreferrer">{{ t('Open :name', { name: group.name }) }} <ArrowUpRight data-icon-role="action" aria-hidden="true" /><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span></a>
                                </li>
                            </ul>
                        </section>
                    </div>
                    <div v-if="urls.requests"><Link class="mx-btn" :href="urls.requests + '?search=' + encodeURIComponent(query)">
                        {{ matches.groups.length ? t('Request on another server') : t('Search the request catalogue') }} <ArrowUpRight data-icon-role="action" aria-hidden="true" />
                    </Link></div>
                </MxSection>
            </Deferred>
        </template>
    </AppShell>
</template>

<style scoped src="../../theme/pages/MemberLibrary.css"></style>
