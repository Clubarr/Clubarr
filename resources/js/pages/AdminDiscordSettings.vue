<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import AdminSettingFields from '../components/AdminSettingFields.vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, fields: Array, redirectUrl: String, commandsUrl: String, saveUrl: String });
const page = usePage();
const form = useForm({ action: 'save', ...Object.fromEntries(props.fields.map(field => [field.id, field.value])) });

function save(action) {
    form.action = action;
    form.post(props.saveUrl, {
        preserveScroll: true,
        onSuccess: () => props.fields.filter(field => field.secret).forEach(field => { form[field.id] = ''; }),
    });
}
</script>

<template>
    <AppShell title="Discord integration" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Discord integration</h1>
            <Link :href="urls.integrations" class="button secondary">All integrations</Link>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <p class="muted">Members can link Discord and receive a role while they have access. Give the bot Manage Roles and place its role above the member role.</p>
            <dl class="endpoints">
                <dt>OAuth redirect URL</dt><dd><code>{{ redirectUrl }}</code></dd>
                <dt>Interactions endpoint URL for slash commands</dt><dd><code>{{ commandsUrl }}</code></dd>
            </dl>
            <form class="settings-form" @submit.prevent="save('save')">
                <AdminSettingFields :fields="fields" :form="form" :disabled="form.processing" />
                <p v-if="form.errors.action" class="errors" role="alert">{{ form.errors.action }}</p>
                <div class="inline">
                    <button class="button primary" :disabled="form.processing">Save Discord settings</button>
                    <button type="button" class="button secondary" :disabled="form.processing" @click="save('test')">Save and test</button>
                    <button type="button" class="button secondary" :disabled="form.processing" @click="save('register')">Save and register commands</button>
                </div>
            </form>
        </section>
    </AppShell>
</template>

<style scoped>
.endpoints dt { font-weight: 600; }
.endpoints dd { margin: .25rem 0 1rem; overflow-wrap: anywhere; }
</style>
