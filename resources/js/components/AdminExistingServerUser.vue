<script setup>
import { ref, watch } from 'vue';

const props = defineProps({ servers: Array, form: Object, optional: Boolean });
const emit = defineEmits(['select']);
const candidates = ref([]);
const problem = ref('');
const loading = ref(false);
const reload = ref(0);

watch([() => props.form.server, reload], async ([id], _, invalidate) => {
    props.form.remote = '';
    candidates.value = [];
    problem.value = '';
    loading.value = false;
    const url = props.servers.find(server => server.id === id)?.userUrl;
    if (!url) return;
    const request = new AbortController();
    invalidate(() => request.abort());
    loading.value = true;
    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok || response.redirected) throw new Error();
        const data = await response.json();
        if (request.signal.aborted) return;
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
        <label v-if="form.server">Existing server user
            <select v-model="form.remote" :disabled="loading || !candidates.length || form.processing" required
                @change="emit('select', candidates.find(user => user.id === form.remote))">
                <option value="" disabled>Choose a user</option>
                <option v-for="user in candidates" :key="user.id" :value="user.id">
                    {{ user.name }}{{ user.email ? ' · ' + user.email : '' }}{{ user.disabled ? ' · Disabled on server' : '' }}
                </option>
            </select>
        </label>
    </div>
    <p v-if="loading || problem" class="muted" role="status">{{ loading ? 'Loading server users…' : problem }}</p>
    <button v-if="problem" type="button" class="button secondary" :disabled="form.processing" @click="reload++">Try again</button>
</template>
