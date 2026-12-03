<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, records: Object,
    search: String, listUrl: String, createUrl: String });
const page = usePage();
const term = ref(props.search);
watch(() => props.search, value => { term.value = value; });
</script>

<template>
    <AppShell title="Pages" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Pages</h1><Link class="button primary" :href="createUrl">New page</Link></header>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <form class="settings-form" @submit.prevent="router.get(listUrl, { search: term || undefined }, { preserveState: true, replace: true })">
                <label>Page title<input v-model.trim="term" type="search" maxlength="120"></label>
                <button class="button secondary">Search</button>
            </form>
            <p v-if="!records.data.length" class="muted">No matching pages.</p>
            <ul v-else class="lines">
                <li v-for="entry in records.data" :key="entry.id">
                    <div><strong>{{ entry.title }}</strong><p class="muted">/p/{{ entry.slug }} · {{ entry.published ? 'Published' : 'Draft' }}<template v-if="entry.in_menu"> · In menu</template></p></div>
                    <div class="row-actions">
                        <a v-if="entry.publicUrl" class="text-link" :href="entry.publicUrl" target="_blank" rel="noopener">Open page</a>
                        <Link class="button secondary" :href="entry.url">Edit</Link>
                    </div>
                </li>
            </ul>
            <PortalPagination :records="records" label="Website pages" />
        </section>
    </AppShell>
</template>

<style scoped>
.lines li { flex-wrap: wrap; overflow-wrap: anywhere; }
</style>
