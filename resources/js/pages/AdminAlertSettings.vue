<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import AdminSettingFields from '../components/AdminSettingFields.vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, events: Object, selected: Array, channels: Array, saveUrl: String });
const page = usePage();
const fields = props.channels.flatMap(channel => channel.fields);
const form = useForm({ events: [...props.selected], test: false, ...Object.fromEntries(fields.map(field => [field.id, field.value])) });

function save(test) {
    form.test = test;
    form.post(props.saveUrl, {
        preserveScroll: true,
        onSuccess: () => fields.filter(field => field.secret).forEach(field => { form[field.id] = ''; }),
    });
}

function remove(channel) {
    if (!window.confirm(`Remove ${channel.name} from notifications?`)) return;
    router.delete(channel.removeUrl, {
        preserveScroll: true,
        onSuccess: () => channel.fields.forEach(field => { form[field.id] = ''; form.clearErrors(field.id); }),
    });
}
</script>

<template>
    <AppShell title="Notifications" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Notifications</h1></header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <ul v-if="page.flash.alertResults?.length" class="surface section" aria-label="Test results" aria-live="polite">
            <li v-for="result in page.flash.alertResults" :key="result.text" :class="{ errors: !result.ok }">{{ result.text }}</li>
        </ul>
        <form class="settings-form" @submit.prevent="save(false)">
            <section class="surface section settings-form">
                <h2>Tell me when</h2>
                <label v-for="(label, event) in events" :key="event" class="checkbox-label">
                    <input v-model="form.events" type="checkbox" :value="event" :disabled="form.processing"> {{ label }}
                </label>
                <p v-if="form.errors.events" class="errors" role="alert">{{ form.errors.events }}</p>
            </section>
            <section v-for="channel in channels" :key="channel.id" class="surface section settings-form">
                <div class="inline channel-title"><h2>{{ channel.name }}</h2><span v-if="channel.configured" class="pill good">Configured</span></div>
                <p class="muted">{{ channel.help }}</p>
                <AdminSettingFields :fields="channel.fields" :form="form" :disabled="form.processing" />
                <button v-if="channel.configured" type="button" class="button secondary" :disabled="form.processing" @click="remove(channel)">Remove {{ channel.name }}</button>
            </section>
            <div class="inline">
                <button type="submit" class="button primary" :disabled="form.processing">Save notifications</button>
                <button type="button" class="button secondary" :disabled="form.processing" @click="save(true)">Save and send test messages</button>
            </div>
        </form>
    </AppShell>
</template>

<style scoped>
.channel-title h2 { margin: 0; }
.settings-form .section { margin-bottom: 0; }
</style>
