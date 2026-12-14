<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import NavBadge from '../components/NavBadge.vue';
import RequestNav from '../components/admin/RequestNav.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import SectionLinks from '../components/admin/SectionLinks.vue';
import { t } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, servers: Array, expiryDays: Number, selectedServer: Number, selectedType: String, policyUrl: String, queueUrl: String,
    sources: Object, sourcesUrl: String,
});
const page = usePage();
const sections = computed(() => [
    { id: 'request-source', label: t('Shared request source') },
    { id: 'request-quota', label: t('Automatic quota return') },
    { id: 'request-connection', label: t('Configure an Arr connection') },
]);
const serverId = ref(props.servers.find(server => server.id === props.selectedServer)?.id ?? props.servers[0]?.id ?? null);
const provider = ref(props.selectedType === 'tv' ? 'tv' : 'movie');
const selected = computed(() => props.servers.find(server => server.id === serverId.value));
const connection = computed(() => selected.value?.connections[provider.value]);
const policy = useForm({ days: props.expiryDays });
const sourcesForm = useForm({ ...props.sources });
const form = useForm({ type: 'movie', enabled: false, use_integration: false, url: '', key: '', profile: null, root: '' });
const options = ref(null);
const optionsError = ref('');
const loading = ref(false);

watch([selected, provider], () => {
    const saved = selected.value?.connections[provider.value];
    form.type = provider.value;
    form.enabled = saved?.enabled ?? false;
    form.use_integration = saved?.usesIntegration ?? false;
    form.url = saved?.url ?? '';
    form.profile = saved?.profile ?? null;
    form.root = saved?.root ?? '';
    form.key = '';
    form.clearErrors();
    options.value = null;
    optionsError.value = '';
}, { immediate: true });

watch(() => form.url, () => { options.value = null; });
watch(() => form.key, () => { options.value = null; });
watch(() => form.use_integration, () => { options.value = null; optionsError.value = ''; form.key = ''; });

async function readOptions() {
    loading.value = true;
    optionsError.value = '';
    try {
        const response = await fetch(selected.value.optionsUrl, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify({ type: form.type, use_integration: form.use_integration, url: form.use_integration ? null : form.url, key: form.use_integration ? null : form.key }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message);
        options.value = data;
        if (!data.profiles.some(profile => profile.id === form.profile)) form.profile = null;
        if (!data.roots.includes(form.root)) form.root = '';
        if (!data.profiles.length || !data.roots.length) {
            optionsError.value = 'Add a quality profile and at least one root folder in Sonarr or Radarr.';
        }
    } catch (error) {
        optionsError.value = error instanceof Error ? error.message : 'Could not load configuration.';
    } finally {
        loading.value = false;
    }
}

function saveConnection() {
    form.transform(data => ({ ...data, url: data.use_integration ? null : data.url, key: data.use_integration ? null : data.key })).post(selected.value.saveUrl, { preserveScroll: true, onSuccess: () => { form.key = ''; } });
}
</script>

<template>
    <AppShell title="Request settings" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader :eyebrow="t('Requests')" :title="t('Request settings')">
            <Link :href="queueUrl" class="cx-btn">{{ t('Request queue') }} <NavBadge :count="page.props.navigationBadges?.['request-settings']" /></Link>
        </PageHeader>
        <RequestNav :urls="urls" :current="current" />
        <SectionLinks :label="t('Request settings')" :sections="sections" />
        <Notice />
        <Panel id="request-source" :title="t('Shared request source')">
            <form class="settings-form" @submit.prevent="sourcesForm.post(sourcesUrl, { preserveScroll: true })">
                <label>Send requests through
                    <select v-model="sourcesForm.provider">
                        <option value="auto">Automatic · Arr when configured, otherwise Seerr</option>
                        <option value="arr">Radarr for films and Sonarr for series</option>
                        <option value="seerr">Seerr</option>
                    </select>
                </label>
                <div v-if="sourcesForm.provider !== 'seerr'" class="form-grid">
                    <label v-for="[type, label] in [['movie', 'Radarr · Films'], ['tv', 'Sonarr · Series']]" :key="type">{{ label }}
                        <select v-model="sourcesForm[type]">
                            <option :value="null">First configured connection</option>
                            <option v-for="server in servers.filter(server => server.enabled && server.connections[type].enabled && (!server.connections[type].usesIntegration || server.connections[type].integrationUrl))" :key="server.id" :value="server.id">{{ server.name }}</option>
                        </select>
                    </label>
                </div>
                <p class="muted">Members send one request to the shared library. Playback links still reflect each member’s available servers.</p>
                <ul v-if="sourcesForm.hasErrors" class="errors" role="alert"><li v-for="(error, field) in sourcesForm.errors" :key="field">{{ error }}</li></ul>
                <button class="button primary" :disabled="sourcesForm.processing">Save shared source</button>
            </form>
        </Panel>
        <Panel id="request-quota" :title="t('Automatic quota return')">
            <form class="settings-form" @submit.prevent="policy.post(policyUrl, { preserveScroll: true })">
                <label for="expiry-days">Request deadline in days</label>
                <div class="inline">
                    <input id="expiry-days" v-model.number="policy.days" type="number" min="1" max="90" required>
                    <button class="button primary" :disabled="policy.processing">Save deadline</button>
                </div>
                <p class="muted">For new direct requests, each missing film or episode returns one request to the quota at the deadline. The weekly quota is shared across servers.</p>
                <p v-if="policy.errors.days" class="request-error" role="alert">{{ policy.errors.days }}</p>
            </form>
        </Panel>

        <Panel id="request-connection" :title="t('Configure an Arr connection')">
            <p v-if="!servers.length" class="muted">Add a media server before setting up Requests.</p>
            <form v-else class="settings-form" @submit.prevent="saveConnection">
                <div class="form-grid">
                    <label>Media server
                        <select v-model="serverId" :disabled="loading || form.processing">
                            <option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}{{ server.enabled ? '' : ' (disabled)' }}</option>
                        </select>
                    </label>
                    <label>Service
                        <select v-model="provider" :disabled="loading || form.processing">
                            <option value="movie">Radarr · Films</option><option value="tv">Sonarr · Series</option>
                        </select>
                    </label>
                </div>
                <label class="checkbox-label"><input v-model="form.enabled" type="checkbox" :disabled="loading || form.processing"> Allow direct requests on this server</label>
                <template v-if="form.enabled">
                    <label v-if="connection?.integrationUrl || form.use_integration" class="cx-check"><input v-model="form.use_integration" type="checkbox" :disabled="loading || form.processing"> {{ t('Use existing integration') }}</label>
                    <div v-if="form.use_integration && connection?.integrationUrl" class="cx-notice is-ok" role="status"><div><strong>{{ t('Using saved connection') }}</strong><p>{{ connection.integrationUrl }}</p><small>{{ t('Choose a quality profile and root folder. No API key needs to be entered again.') }}</small></div></div>
                    <p v-else-if="form.use_integration" class="cx-notice is-warn" role="status">{{ t('The linked integration is unavailable.') }} <Link v-if="urls.integrations" :href="urls.integrations">{{ t('Open integrations') }}</Link></p>
                    <template v-else>
                        <p v-if="!connection?.integrationUrl && urls.integrations" class="cx-hint"><Link :href="urls.integrations">{{ t('Open integrations') }}</Link></p>
                        <label>Internal address<input v-model.trim="form.url" type="url" required :disabled="loading" placeholder="http://192.168.1.10:7878"></label>
                        <label>API key<input v-model="form.key" type="password" autocomplete="off" :disabled="loading" placeholder="Leave empty to use a saved key"></label>
                    </template>
                    <button class="button secondary" type="button" :disabled="(form.use_integration ? !connection?.integrationUrl : !form.url) || loading || form.processing" @click="readOptions">{{ loading ? 'Connecting…' : 'Load profiles and folders' }}</button>
                    <p v-if="optionsError" class="request-error" role="alert">{{ optionsError }}</p>
                    <div v-if="options" class="form-grid">
                        <label>Quality profile
                            <select v-model="form.profile" required>
                                <option :value="null" disabled>Choose a profile</option>
                                <option v-for="profile in options.profiles" :key="profile.id" :value="profile.id">{{ profile.name }}</option>
                            </select>
                        </label>
                        <label>Root folder
                            <select v-model="form.root" required>
                                <option value="" disabled>Choose a folder</option>
                                <option v-for="root in options.roots" :key="root">{{ root }}</option>
                            </select>
                        </label>
                    </div>
                </template>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <button class="button primary" :disabled="loading || form.processing || (form.enabled && (!options || !form.profile || !form.root))">Save connection</button>
            </form>
        </Panel>
    </AppShell>
</template>
