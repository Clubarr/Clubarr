<script setup>
import { usePage, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, ChevronLeft, ChevronRight, Plus, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, title: String, search: String,
    placeholder: String, stateLabel: String, records: Object, createUrl: String, createLabel: String, manageUrl: String, role: String });
const page = usePage();
const term = ref(props.search);
const role = ref(props.role);
watch(() => props.search, value => { term.value = value; });
watch(() => props.role, value => { role.value = value; });

function search() {
    router.get(props.urls[props.current], { search: term.value || undefined, role: role.value === 'admins' ? 'admins' : undefined }, { preserveState: true, replace: true });
}
</script>

<template>
    <AppShell :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><p class="eyebrow">Club management</p><h1>{{ title }}</h1></div>
            <div class="row-actions">
                <a v-if="manageUrl" class="button secondary" :href="manageUrl">Bulk member tools</a>
                <Link v-if="createUrl" class="button primary" :href="createUrl"><Plus :size="18" /> {{ createLabel }}</Link>
            </div>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <form class="search inline" @submit.prevent="search">
                <label class="sr-only" for="search">{{ placeholder }}</label>
                <input id="search" v-model="term" type="search" :placeholder="placeholder">
                <label v-if="role" class="sr-only" for="directory-role">Account type</label>
                <select v-if="role" id="directory-role" v-model="role" @change="search"><option value="members">Members</option><option value="admins">Administrators</option></select>
                <button class="button secondary"><Search :size="16" /> Search</button>
            </form>
            <div v-if="records.data.length" class="table-wrap">
                <table>
                    <thead><tr><th>Name</th><th>{{ stateLabel }}</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody><tr v-for="record in records.data" :key="record.id">
                        <td><strong>{{ record.name }}</strong><small>{{ record.detail }}</small></td>
                        <td><span class="pill" :class="{ good: record.good }">{{ record.state }}</span></td>
                        <td><Link v-if="record.manage" class="text-link" :href="record.manage" :aria-label="`Manage ${record.name}`"><ArrowUpRight :size="18" /></Link></td>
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
