<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import PortalPagination from '../components/PortalPagination.vue';
import AdminSectionNav from '../components/AdminSectionNav.vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import EmptyState from '../components/admin/EmptyState.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, mailLinks: Array, entries: Object, filters: Object, kinds: Object, members: Object });
const page = usePage();
const filters = reactive({ ...props.filters });
const dialog = ref(null);
const message = ref(null);
const problem = ref('');
let previewRequest;

function search() {
    router.get(props.mailLinks.find(link => link.id === 'mail-log').url, { ...filters, oldest: filters.oldest ? 1 : undefined }, { preserveState: true, replace: true });
}

async function read(entry) {
    previewRequest?.abort();
    const request = new AbortController();
    previewRequest = request;
    message.value = null;
    problem.value = '';
    try {
        const response = await fetch(entry.previewUrl, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok || response.redirected) throw new Error();
        const body = await response.json();
        if (request.signal.aborted) return;
        message.value = body;
        dialog.value.showModal();
    } catch {
        if (!request.signal.aborted) problem.value = 'Could not load the message.';
    }
}

function resend(entry) {
    if (window.confirm(`Send this message again to ${entry.to}?`)) router.post(entry.resendUrl, {}, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Mail log" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Mail" title="Mail log" description="Find, review and resend retained email messages." />
        <AdminSectionNav :links="mailLinks" :current="current" label="Mail administration" />
        <Notice />
        <p v-if="page.flash.problem || problem" class="cx-error" role="alert">{{ page.flash.problem || problem }}</p>
        <Panel title="Filter messages"><form class="cx-settings-fields" @submit.prevent="search">
            <label class="cx-field">Search subject or recipient <input v-model.trim="filters.q" type="search" maxlength="150"></label>
            <label class="cx-field">Kind <select v-model="filters.kind"><option value="">All</option><option v-for="(label, id) in kinds" :key="id" :value="id">{{ label }}</option></select></label>
            <label class="cx-field">Member <select v-model="filters.member"><option value="">All</option><option v-for="(label, id) in members" :key="id" :value="Number(id)">{{ label }}</option></select></label>
            <label class="cx-check"><input v-model="filters.oldest" type="checkbox"> Oldest first</label>
            <button class="cx-btn is-primary">Filter</button>
        </form></Panel>
        <Panel title="Messages">
            <EmptyState v-if="!entries.data.length" title="No matching mail" text="Try changing the filters." />
            <article v-for="entry in entries.data" :key="entry.id" class="log-row">
                <div><h2>{{ entry.subject }}</h2><p class="cx-hint">{{ entry.to }} · {{ entry.kind }} · {{ entry.when }}</p></div>
                <div v-if="entry.hasWords" class="cx-actions">
                    <button class="cx-btn" type="button" @click="read(entry)">Read</button>
                    <button class="cx-btn" type="button" @click="resend(entry)">Send again</button>
                </div>
                <span v-else class="cx-hint">Message content unavailable</span>
            </article>
            <PortalPagination :records="entries" label="Pagination" />
        </Panel>
        <dialog ref="dialog" class="cx-dialog cx-settings-dialog preview" aria-label="Email preview" @close="message = null">
            <div v-if="message" class="cx-dialog-body">
                <h2>{{ message.subject }}</h2>
                <iframe v-if="message.html !== null" title="Email contents" sandbox="" referrerpolicy="no-referrer" :srcdoc="message.html"></iframe>
                <pre v-else>{{ message.text }}</pre>
            </div>
            <div class="cx-dialog-foot"><button type="button" class="cx-btn" @click="dialog.close()">Close</button></div>
        </dialog>
    </AppShell>
</template>

<style scoped>
.log-row { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .75rem; border-bottom: 1px solid var(--cx-line); padding-block: .7rem; overflow-wrap: anywhere; }
.log-row h2 { font-size: 1rem; margin: 0; }
.log-row p { margin: .25rem 0 0; }
.preview { margin: auto; width: min(52rem, 94vw); color: var(--cx-text); }
.preview iframe { display: block; width: 100%; height: 60vh; border: 0; background: white; margin-bottom: 1rem; }
.preview pre { white-space: pre-wrap; overflow-wrap: anywhere; }
</style>
