<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import PortalPagination from '../components/PortalPagination.vue';
import AdminSectionNav from '../components/AdminSectionNav.vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, mailLinks: Array, entries: Object, search: String, count: Number, createUrl: String });
const page = usePage();
const query = ref(props.search);

function action(entry, action) {
    if (action === 'send' && !window.confirm(`Send this newsletter to ${props.count} subscribed members now?`)) return;
    router.post(entry.actionUrl, { action }, { preserveScroll: true });
}

function remove(entry) {
    if (window.confirm('Delete this newsletter?')) router.delete(entry.deleteUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Newsletters" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Newsletters</h1><Link :href="createUrl" class="button primary">New newsletter</Link></header>
        <AdminSectionNav :links="mailLinks" :current="current" label="Mail administration" />
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <p v-if="page.flash.problem" class="errors" role="alert">{{ page.flash.problem }}</p>
        <form class="surface section settings-form" @submit.prevent="router.get(mailLinks.find(link => link.id === current).url, { q: query || undefined }, { preserveState: true, replace: true })">
            <label>Search subject <input v-model.trim="query" type="search" maxlength="150"></label>
            <button class="button secondary">Search</button>
        </form>
        <section class="surface section">
            <p v-if="!entries.data.length" class="muted">No matching newsletters.</p>
            <article v-for="entry in entries.data" :key="entry.id" class="newsletter">
                <div>
                    <h2>{{ entry.subject }}</h2>
                    <p class="muted">{{ entry.status }}<template v-if="entry.sentAt"> · {{ entry.sentAt }} · {{ entry.recipients }} recipients</template><template v-else-if="entry.sendAt"> · {{ entry.sendAt }}</template></p>
                </div>
                <div class="inline">
                    <Link v-if="entry.editable" :href="entry.editUrl" class="button secondary">Edit</Link>
                    <button v-if="entry.testable" class="button secondary" @click="action(entry, 'test')">Send me a test</button>
                    <button v-if="entry.editable" class="button primary" @click="action(entry, 'send')">Send now</button>
                    <button v-if="entry.deletable" class="button secondary" @click="remove(entry)">Delete</button>
                </div>
            </article>
            <PortalPagination :records="entries" label="Pagination" />
        </section>
    </AppShell>
</template>

<style scoped>
.newsletter { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .75rem; border-bottom: 1px solid var(--line); padding-block: .7rem; overflow-wrap: anywhere; }
.newsletter h2 { font-size: 1.1rem; margin: 0; }
.newsletter p { margin: .25rem 0 0; }
</style>
