<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, records: Object,
    search: String, listUrl: String, createUrl: String });
const term = ref(props.search);
watch(() => props.search, value => { term.value = value; });
</script>

<template>
    <AppShell title="Pages" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Website" title="Pages" description="Manage your public pages and navigation."><Link class="cx-btn is-primary" :href="createUrl">New page</Link></PageHeader>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <Notice />
        <Panel title="Public pages">
            <form class="cx-settings-fields" @submit.prevent="router.get(listUrl, { search: term || undefined }, { preserveState: true, replace: true })">
                <label class="cx-field">Page title<input v-model.trim="term" type="search" maxlength="120"></label>
                <button class="cx-btn">Search</button>
            </form>
            <EmptyState v-if="!records.data.length" title="No matching pages" text="Create a page or change the search." />
            <ul v-else class="cx-list">
                <li v-for="entry in records.data" :key="entry.id">
                    <div class="cx-list-main"><strong>{{ entry.title }}</strong><span>/p/{{ entry.slug }} · {{ entry.published ? 'Published' : 'Draft' }}<template v-if="entry.in_menu"> · In menu</template></span></div>
                    <div class="cx-actions">
                        <a v-if="entry.publicUrl" class="cx-link" :href="entry.publicUrl" target="_blank" rel="noopener">Open page</a>
                        <Link class="cx-btn" :href="entry.url">Edit</Link>
                    </div>
                </li>
            </ul>
            <PortalPagination :records="records" label="Website pages" />
        </Panel>
    </AppShell>
</template>

<style scoped>
.cx-list li { flex-wrap: wrap; overflow-wrap: anywhere; }
</style>
