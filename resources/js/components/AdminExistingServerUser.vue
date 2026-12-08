<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({ servers: Array, form: Object, optional: Boolean });
const emit = defineEmits(['select']);
const candidates = ref([]);
const problem = ref('');
const loading = ref(false);
const reload = ref(0);
const search = ref('');
const selectedServer = computed(() => props.servers.find(server => server.id === props.form.server));
const selectedUser = computed(() => candidates.value.find(user => user.id === props.form.remote));
const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();
    return candidates.value.filter(user => user.id === props.form.remote || !term
        || [user.name, user.email].some(value => String(value ?? '').toLowerCase().includes(term)));
});

watch([() => props.form.server, reload], async ([id, revision], [previousId, previousRevision], invalidate) => {
    props.form.remote = '';
    emit('select', null);
    candidates.value = [];
    search.value = '';
    problem.value = '';
    loading.value = false;
    const url = props.servers.find(server => server.id === id)?.userUrl;
    if (!url) return;
    const request = new AbortController();
    invalidate(() => request.abort());
    const fresh = id === previousId && revision !== previousRevision;
    loading.value = true;
    try {
        const response = await fetch(fresh ? url + (url.includes('?') ? '&' : '?') + 'refresh=1' : url,
            { headers: { Accept: 'application/json' }, cache: 'no-store', signal: request.signal });
        if (!response.ok || response.redirected) throw new Error();
        const data = await response.json();
        if (request.signal.aborted) return;
        if (!Array.isArray(data.users)) throw new Error();
        candidates.value = data.users;
        if (!data.users.length) problem.value = 'No unlinked users found on this server.';
    } catch {
        if (!request.signal.aborted) problem.value = 'Could not load server users.';
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
});
</script>

<template>
    <div class="form-grid">
        <label>Server
            <select v-model="form.server" :required="!optional" :disabled="form.processing">
                <option value="" :disabled="!optional">{{ optional ? 'No server yet' : 'Choose a server' }}</option>
                <option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }} ({{ server.type }})</option>
            </select>
        </label>
        <label v-if="form.server && candidates.length">Search available users
            <input v-model="search" type="search" placeholder="Username or email" :disabled="form.processing">
        </label>
        <label v-if="form.server">Existing server user
            <select v-model="form.remote" :disabled="loading || !candidates.length || form.processing" required
                @change="emit('select', selectedUser)">
                <option value="" disabled>Choose a user</option>
                <option v-for="user in filtered" :key="user.id" :value="user.id">
                    {{ user.name }}{{ user.email ? ' · ' + user.email : '' }}{{ user.disabled ? ' · Disabled on server' : '' }}
                </option>
            </select>
        </label>
    </div>
    <div v-if="form.server" class="row-actions">
        <button type="button" class="button secondary" :disabled="loading || form.processing" @click="reload++">Refresh server users</button>
        <span v-if="candidates.length" class="muted" role="status">{{ filtered.length }} of {{ candidates.length }} available users shown</span>
    </div>
    <p v-if="loading || problem" class="muted" role="status">{{ loading ? 'Loading server users…' : problem }}</p>
    <p v-else-if="candidates.length && !filtered.length" class="muted">No users match the search.</p>
    <section v-if="selectedUser && selectedServer" class="link-review" aria-label="Review selected server account">
        <strong>Review selected account</strong>
        <span>Server: {{ selectedServer.name }} ({{ selectedServer.type }})</span>
        <span>Username: {{ selectedUser.name }}</span>
        <span v-if="selectedUser.email">Server email: {{ selectedUser.email }}</span>
        <span>Server state: {{ selectedUser.disabled ? 'Disabled' : 'Not marked disabled' }}</span>
        <small class="muted">Confirm this is the intended account. Linking does not copy passwords, library permissions or viewing history, and does not remove other server accounts.</small>
    </section>
</template>

<style scoped>
.link-review { display: grid; gap: .35rem; padding: .8rem; border: 1px solid var(--line); border-radius: .65rem; overflow-wrap: anywhere; }
</style>
