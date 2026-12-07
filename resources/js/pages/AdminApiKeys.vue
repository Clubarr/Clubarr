<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, keys: Array, createUrl: String, scopes: Object, openapiUrl: String, webhooksUrl: String });
const page = usePage();
const form = useForm({ name: '', can_invite: false, scopes: [], rate_limit: '' });
const query = ref('');
const keys = computed(() => props.keys.filter(key => key.name.toLowerCase().includes(query.value.trim().toLowerCase())));
const token = ref('');
const copyResult = ref('');
watch(() => page.flash.newApiKey, value => { token.value = value ?? ''; copyResult.value = ''; }, { immediate: true });

function issue() {
    form.transform(data => ({ ...data, rate_limit: data.rate_limit === '' ? null : data.rate_limit })).post(props.createUrl, { preserveScroll: true, onSuccess: () => form.reset() });
}

function revoke(key) {
    if (window.confirm(`Revoke ${key.name}? Programs using this key will lose access immediately.`)) {
        router.delete(key.revokeUrl, { preserveScroll: true });
    }
}

async function copyToken() {
    try {
        await navigator.clipboard.writeText(token.value);
        copyResult.value = 'Copied.';
    } catch {
        copyResult.value = 'Select the key and copy it manually.';
    }
}
</script>

<template>
    <AppShell title="API keys" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>API keys</h1></header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section v-if="token" class="surface section" aria-label="New API key" aria-live="polite">
            <h2>New API key</h2>
            <p>Copy it now. Clubarr only shows the full key once. Send it as <code>Authorization: Bearer &lt;key&gt;</code>.</p>
            <code class="new-key">{{ token }}</code>
            <div class="inline">
                <button type="button" class="button secondary" @click="copyToken">Copy key</button>
                <button type="button" class="button secondary" @click="token = ''">Hide key</button>
                <span v-if="copyResult" role="status">{{ copyResult }}</span>
            </div>
        </section>
        <p class="muted">
            <a v-if="openapiUrl" :href="openapiUrl" target="_blank" rel="noopener noreferrer">API description (openapi.json)</a>
            <template v-if="openapiUrl && webhooksUrl"> · </template>
            <Link v-if="webhooksUrl" :href="webhooksUrl">Webhooks</Link>
        </p>
        <section class="surface section">
            <h2>Create a key</h2>
            <p class="muted">Keys give other applications access to the Clubarr API at <code>/api/v1</code>. By default they can only read status, members and invitations.</p>
            <form class="settings-form" @submit.prevent="issue">
                <label>Name <input v-model.trim="form.name" placeholder="e.g. Home Assistant" maxlength="60" required :disabled="form.processing"></label>
                <p v-if="form.errors.name" class="errors" role="alert">{{ form.errors.name }}</p>
                <label class="checkbox-label"><input v-model="form.can_invite" type="checkbox" :disabled="form.processing"> May create invitations from templates</label>
                <fieldset class="scope-box">
                    <legend>Scopes</legend>
                    <p class="muted">Tick what the key may do. With none ticked it works as before: read, and create invitations if allowed above.</p>
                    <label v-for="(label, scope) in scopes" :key="scope" class="checkbox-label"><input v-model="form.scopes" type="checkbox" :value="scope" :disabled="form.processing"> {{ label }} <code>{{ scope }}</code></label>
                </fieldset>
                <p v-if="form.errors.scopes" class="errors" role="alert">{{ form.errors.scopes }}</p>
                <label>Requests per minute (optional) <input v-model="form.rate_limit" type="number" min="1" max="6000" inputmode="numeric" :disabled="form.processing"></label>
                <p v-if="form.errors.rate_limit" class="errors" role="alert">{{ form.errors.rate_limit }}</p>
                <button class="button primary" :disabled="form.processing">Create API key</button>
            </form>
        </section>
        <section class="surface section settings-form">
            <h2>Issued keys</h2>
            <label v-if="props.keys.length">Search by name <input v-model="query" type="search"></label>
            <p v-if="!keys.length" class="muted">{{ props.keys.length ? 'No matching keys.' : 'No API keys have been issued.' }}</p>
            <article v-for="key in keys" :key="key.id" class="key-row">
                <div>
                    <h3>{{ key.name }} <code>{{ key.hint }}…</code></h3>
                    <p class="muted">{{ key.scopes ? 'Scopes: ' + key.scopes.map(s => scopes[s] ?? s).join(', ') : (key.canInvite ? 'Can create invitations' : 'Read only') }} · {{ key.rateLimit ? key.rateLimit + ' requests per minute' : 'Default rate limit' }} · Last used {{ key.lastUsed ?? 'never' }}</p>
                    <p class="muted">Created {{ key.created }}<template v-if="key.creator"> by {{ key.creator }}</template></p>
                    <p v-if="key.active === false" class="field-error">Not working: the admin who made it is no longer an active admin. Revoke it and make a new one.</p>
                </div>
                <button type="button" class="button secondary" :aria-label="'Revoke ' + key.name" @click="revoke(key)">Revoke</button>
            </article>
        </section>
    </AppShell>
</template>

<style scoped>
.new-key { display: block; overflow-wrap: anywhere; user-select: all; margin-block: .75rem; }
.key-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; border-top: 1px solid var(--line); padding-top: .75rem; overflow-wrap: anywhere; }
.scope-box { border: 1px solid var(--line); border-radius: .5rem; padding: .75rem; display: grid; gap: .4rem; }
.key-row h3, .key-row p { margin: 0; }
.key-row h3 { margin-bottom: .2rem; }
</style>
