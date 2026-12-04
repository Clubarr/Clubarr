<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, destinations: Array, recent: Object });
const page = usePage();
const selected = ref(props.destinations[0]?.id ?? '');
const connection = computed(() => props.destinations.find(row => row.id === selected.value));
const issues = ref(null);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const retry = useForm({});
let pending;

async function load(refresh = false) {
    pending?.abort();
    if (!connection.value) return;
    pending = new AbortController();
    const { signal } = pending;
    busy.value = true;
    error.value = notice.value = '';
    if (!refresh) issues.value = null;
    try {
        const headers = { Accept: 'application/json' };
        if (refresh) headers['X-CSRF-TOKEN'] = page.props.csrfToken;
        const response = await fetch(connection.value.url, { method: refresh ? 'POST' : 'GET', headers, signal });
        const data = await response.json();
        if (signal.aborted) return;
        if (!response.ok) throw new Error(data.message);
        if (refresh) notice.value = data.message;
        else issues.value = data;
    } catch (failure) {
        if (!signal.aborted) error.value = failure instanceof SyntaxError ? 'Arr is unavailable. Try again.' : failure.message;
    } finally {
        if (!signal.aborted) busy.value = false;
    }
}

onMounted(() => load());
onUnmounted(() => pending?.abort());
</script>

<template>
    <AppShell title="Request queue" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Request queue</h1>
            <Link :href="urls.requestSettings" class="button secondary">Request settings</Link>
        </header>
        <section class="surface section">
            <h2>Download and import issues</h2>
            <p v-if="!destinations.length">Connect Radarr or Sonarr in Request settings.</p>
            <template v-else>
                <label>Destination
                    <select v-model="selected" @change="load()">
                        <option v-for="row in destinations" :key="row.id" :value="row.id">{{ row.label }}</option>
                    </select>
                </label>
                <div class="row-actions">
                    <button class="button secondary" type="button" :disabled="busy" @click="load()">Reload queue</button>
                    <button class="button secondary" type="button" :disabled="busy" @click="load(true)">Ask Arr to recheck downloads</button>
                </div>
                <p v-if="busy" class="muted" role="status">Contacting Arr…</p>
                <p v-if="error" class="request-error" role="alert">{{ error }}</p>
                <p v-if="notice" role="status">{{ notice }}</p>
                <ul v-if="issues?.items.length" class="lines">
                    <li v-for="(row, index) in issues.items" :key="index">
                        <div>
                            <strong>{{ row.title }}</strong>
                            <span v-for="detail in row.detail" :key="detail">{{ detail }}</span>
                        </div>
                        <span class="pill">{{ row.status }}</span>
                    </li>
                </ul>
                <p v-else-if="issues" class="muted">No issues reported in the items checked.</p>
                <p v-if="issues?.more" class="muted">Showing issues from the first 100 downloads.</p>
            </template>
        </section>
        <section class="surface section">
            <h2>Clubarr requests needing attention</h2>
            <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
            <ul v-if="recent.data.length" class="lines">
                <li v-for="entry in recent.data" :key="entry.id">
                    <div>
                        <strong>{{ entry.title }} · {{ entry.server }}</strong>
                        <span>{{ entry.error }}</span>
                        <span v-if="entry.nextRetry">Next automatic check {{ entry.nextRetry }}</span>
                        <span v-if="entry.refund">{{ entry.refund }} {{ entry.refund === 1 ? 'request returned' : 'requests returned' }}</span>
                        <span v-else-if="entry.deadline">Deadline {{ entry.deadline }}</span>
                    </div>
                    <button v-if="entry.retryUrl" class="button secondary" type="button" :disabled="retry.processing"
                        @click="retry.post(entry.retryUrl, { preserveScroll: true })">Retry request</button>
                </li>
            </ul>
            <p v-else class="muted">No request issues recorded.</p>
            <PortalPagination :records="recent" label="Request issue pages" />
        </section>
    </AppShell>
</template>
