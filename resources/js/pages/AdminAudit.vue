<script setup>
import { Link, router } from '@inertiajs/vue3';
import { Download, ListChecks, Search, X } from '../../theme/icons.js';
import { computed, reactive, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import { number } from '../support/format.js';
import { t } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, entries: Object, actions: Array, areas: Array, actors: Array,
    search: String, action: String, area: String, actor: Number, from: String, to: String, oldest: Boolean, total: Number,
});
const fields = () => ({ q: props.search ?? '', action: props.action ?? '', area: props.area ?? '', actor: props.actor ?? '', from: props.from ?? '', to: props.to ?? '', oldest: props.oldest });
const filters = reactive(fields());
const showIp = ref(false);
watch(() => [props.search, props.action, props.area, props.actor, props.from, props.to, props.oldest], () => Object.assign(filters, fields()));

const params = computed(() => Object.fromEntries(Object.entries({ ...filters, oldest: filters.oldest ? 1 : '' }).filter(([, v]) => v !== '' && v !== null && v !== false)));
const active = computed(() => Object.keys(params.value).filter(k => k !== 'oldest').length > 0);
const appliedParams = computed(() => Object.fromEntries(Object.entries({ ...fields(), oldest: props.oldest ? 1 : '' }).filter(([, v]) => v !== '' && v !== null && v !== false)));
const dirty = computed(() => new URLSearchParams(params.value).toString() !== new URLSearchParams(appliedParams.value).toString());
const exportUrl = computed(() => (props.urls.auditExport ? `${props.urls.auditExport}?${new URLSearchParams(appliedParams.value)}` : null));
const areaActions = computed(() => (filters.area ? props.actions.filter(a => a.startsWith(`${filters.area}.`)) : props.actions));

function apply() {
    router.get(props.urls.audit, params.value, { preserveState: true, preserveScroll: true });
}
function reset() {
    Object.assign(filters, { q: '', action: '', area: '', actor: '', from: '', to: '', oldest: false });
    apply();
}
const tone = action => (/(failed|denied|removed|deleted|revoked|disabled|restored)/.test(action) ? 'is-warn' : /(created|added|approved|enabled)/.test(action) ? 'is-ok' : '');
</script>

<template>
    <AppShell title="Audit log" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="System" title="Audit log" description="Who did what, and when. Secrets are never written here.">
            <a v-if="exportUrl" class="cx-btn" :href="exportUrl"><Download data-icon-role="action" /> Export CSV</a>
        </PageHeader>

        <p v-if="dirty" class="cx-hint" role="status">{{ t('Apply filters to change the displayed results and CSV export.') }}</p>
        <Panel title="Filters" :icon="Search">
            <form class="cx-form-grid" aria-label="Filter the audit log" @submit.prevent="apply">
                <label class="cx-field">Search <input v-model.trim="filters.q" type="search" maxlength="120" placeholder="Action, email, IP or detail"></label>
                <label class="cx-field">Area
                    <select v-model="filters.area" @change="filters.action = ''"><option value="">All areas</option><option v-for="name in areas" :key="name" :value="name">{{ name }}</option></select>
                </label>
                <label class="cx-field">Action
                    <select v-model="filters.action"><option value="">All actions</option><option v-for="name in areaActions" :key="name" :value="name">{{ name }}</option></select>
                </label>
                <label class="cx-field">Who
                    <select v-model="filters.actor"><option value="">Anyone</option><option v-for="person in actors" :key="person.id" :value="person.id">{{ person.label }}</option></select>
                </label>
                <label class="cx-field">From <input v-model="filters.from" type="date" :max="filters.to || undefined"></label>
                <label class="cx-field">To <input v-model="filters.to" type="date" :min="filters.from || undefined"></label>
                <label class="cx-field">Order
                    <select v-model="filters.oldest"><option :value="false">Newest first</option><option :value="true">Oldest first</option></select>
                </label>
                <div class="cx-actions audit-filter-actions">
                    <button class="cx-btn is-primary"><Search data-icon-role="inline" /> Apply filters</button>
                    <button v-if="active" type="button" class="cx-btn is-ghost" @click="reset"><X data-icon-role="inline" /> Clear</button>
                </div>
            </form>
        </Panel>

        <Panel :title="`${number(total)} ${total === 1 ? 'entry' : 'entries'}`" :icon="ListChecks" flush>
            <template #actions><label class="cx-check"><input v-model="showIp" type="checkbox"> Show IP addresses</label></template>
            <div v-if="entries.data.length" class="cx-table-wrap" role="region" tabindex="0" aria-label="Audit entries">
                <table>
                    <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Details</th><th v-if="showIp" scope="col">IP address</th></tr></thead>
                    <tbody>
                        <tr v-for="entry in entries.data" :key="entry.id">
                            <td class="audit-time"><time :datetime="entry.at">{{ entry.when }}</time></td>
                            <td>{{ entry.who }}</td>
                            <td><span class="cx-status" :class="tone(entry.action)">{{ entry.action }}</span></td>
                            <td class="audit-detail">{{ entry.details }}</td>
                            <td v-if="showIp" class="cx-mono">{{ entry.ip }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else :icon="ListChecks" title="No matching entries" :text="active ? 'Try fewer filters.' : 'Actions appear here as staff and Clubarr take them.'" />
            <template v-if="entries.last_page > 1" #footer>
                <nav class="cx-actions" aria-label="Audit log pages">
                    <Link v-if="entries.prev_page_url" class="cx-btn is-sm" :href="entries.prev_page_url" preserve-state preserve-scroll>Previous</Link>
                    <span>Page {{ entries.current_page }} of {{ entries.last_page }}</span>
                    <Link v-if="entries.next_page_url" class="cx-btn is-sm" :href="entries.next_page_url" preserve-state preserve-scroll>Next</Link>
                </nav>
            </template>
        </Panel>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminAudit.css"></style>
