<script setup>
import { Link, router } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, entries: Object, actions: Array, search: String, action: String, oldest: Boolean });
const searchTerm = ref(props.search);
const action = ref(props.action);
const oldest = ref(props.oldest);
const showIp = ref(false);

watch(() => [props.search, props.action, props.oldest], ([nextSearch, nextAction, nextOldest]) => {
    searchTerm.value = nextSearch;
    action.value = nextAction;
    oldest.value = nextOldest;
});

function filter() {
    router.get(props.urls.audit, { q: searchTerm.value || undefined, action: action.value || undefined, oldest: oldest.value ? 1 : undefined }, { preserveState: true });
}
</script>

<template>
    <AppShell title="Audit log" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Audit log</h1></header>
        <section class="surface section">
            <form class="audit-filters" aria-label="Filter audit log" @submit.prevent="filter">
                <label>Search<input v-model.trim="searchTerm" type="search" maxlength="120" placeholder="Action or email"></label>
                <label>Action<select v-model="action"><option value="">All actions</option><option v-for="name in actions" :key="name" :value="name">{{ name }}</option></select></label>
                <label>Order<select v-model="oldest"><option :value="false">Newest first</option><option :value="true">Oldest first</option></select></label>
                <button class="button secondary"><Search :size="17" /> Apply filters</button>
                <label class="audit-ip"><input v-model="showIp" type="checkbox"> Show IP addresses</label>
            </form>
            <div v-if="entries.data.length" class="table-wrap">
                <table>
                    <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Details</th><th v-if="showIp" scope="col">IP address</th></tr></thead>
                    <tbody>
                        <tr v-for="entry in entries.data" :key="entry.id">
                            <td>{{ entry.when }}</td>
                            <td>{{ entry.who }}</td>
                            <td><span class="pill">{{ entry.action }}</span></td>
                            <td class="audit-details">{{ entry.details }}</td>
                            <td v-if="showIp">{{ entry.ip }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="muted">No matching log entries.</p>
            <nav v-if="entries.last_page > 1" class="audit-pagination" aria-label="Audit log pages">
                <Link v-if="entries.prev_page_url" class="button secondary" :href="entries.prev_page_url" preserve-state>Previous</Link>
                <span>Page {{ entries.current_page }} of {{ entries.last_page }}</span>
                <Link v-if="entries.next_page_url" class="button secondary" :href="entries.next_page_url" preserve-state>Next</Link>
            </nav>
        </section>
    </AppShell>
</template>

<style scoped>
.audit-filters { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; margin-bottom: 1.25rem; }
.audit-filters label { display: grid; gap: .35rem; min-width: 0; }
.audit-filters select, .audit-filters input { max-width: 100%; }
.audit-filters .audit-ip { display: flex; align-items: center; gap: .4rem; align-self: center; }
.audit-details { min-width: 12rem; overflow-wrap: anywhere; }
.audit-pagination { display: flex; flex-wrap: wrap; gap: .7rem; align-items: center; margin-top: 1rem; }
</style>
