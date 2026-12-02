<script setup>
import { usePage, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, ChevronLeft, ChevronRight, Plus, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, title: String, search: String,
    placeholder: String, stateLabel: String, records: Object, createUrl: String, createLabel: String, manageUrl: String });
const page = usePage();
const term = ref(props.search);
watch(() => props.search, value => { term.value = value; });

function search() {
    router.get(props.urls[props.current], { search: term.value || undefined }, { preserveState: true, replace: true });
}
</script>

<template>
    <AppShell :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><p class="eyebrow">Club management</p><h1>{{ title }}</h1></div>
            <div class="row-actions">
                <a class="button secondary" :href="manageUrl">Management tools</a>
                <a v-if="createUrl" class="button primary" :href="createUrl"><Plus :size="18" /> {{ createLabel }}</a>
            </div>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <form class="search inline" @submit.prevent="search">
                <label class="sr-only" for="search">{{ placeholder }}</label>
                <input id="search" v-model="term" type="search" :placeholder="placeholder">
                <button class="button secondary"><Search :size="16" /> Search</button>
            </form>
            <div v-if="records.data.length" class="table-wrap">
                <table>
                    <thead><tr><th>Name</th><th>{{ stateLabel }}</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody><tr v-for="record in records.data" :key="record.id">
                        <td><strong>{{ record.name }}</strong><small>{{ record.detail }}</small></td>
                        <td><span class="pill" :class="{ good: record.good }">{{ record.state }}</span></td>
                        <td><a v-if="record.manage" class="text-link" :href="record.manage" :aria-label="`Manage ${record.name}`"><ArrowUpRight :size="18" /></a></td>
                    </tr></tbody>
                </table>
            </div>
            <p v-else class="muted">No matching records.</p>
            <nav v-if="records.last_page > 1" class="pagination" aria-label="Directory pages">
                <Link v-if="records.prev_page_url" class="icon-button" :href="records.prev_page_url" aria-label="Previous page"><ChevronLeft :size="20" /></Link>
                <span>Page {{ records.current_page }} of {{ records.last_page }}</span>
                <Link v-if="records.next_page_url" class="icon-button" :href="records.next_page_url" aria-label="Next page"><ChevronRight :size="20" /></Link>
            </nav>
        </section>
    </AppShell>
</template>
