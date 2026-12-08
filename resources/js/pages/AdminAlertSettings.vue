<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import AdminSettingFields from '../components/AdminSettingFields.vue';
import AppShell from '../components/AppShell.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, events: Object, selected: Array, eventChannels: Object, repeatMinutes: Number, channels: Array, saveUrl: String });
const page = usePage();
const fields = props.channels.flatMap(channel => channel.fields);
const form = useForm({ events: [...props.selected], eventChannels: Object.fromEntries(Object.keys(props.events).map(event => [event, [...(props.eventChannels?.[event] ?? props.channels.map(channel => channel.id))]])), repeatMinutes: props.repeatMinutes ?? 0, test: false, ...Object.fromEntries(fields.map(field => [field.id, field.value])) });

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
                <p class="muted">{{ t('Choose which configured channels receive each event. No selected channel means no external alert for that event.') }}</p>
                <fieldset v-for="(label, event) in events" :key="event" class="nc-rule">
                    <legend><label class="checkbox-label"><input v-model="form.events" type="checkbox" :value="event" :disabled="form.processing"> {{ label }}</label></legend>
                    <div class="nc-rule-channels">
                        <label v-for="channel in channels" :key="channel.id" class="checkbox-label">
                            <input v-model="form.eventChannels[event]" type="checkbox" :value="channel.id" :disabled="form.processing || !form.events.includes(event)"> {{ channel.name }}
                        </label>
                    </div>
                </fieldset>
                <p v-for="(error,key) in form.errors" v-show="key.startsWith('eventChannels')" :key="key" class="errors" role="alert">{{ error }}</p>
                <label class="cx-field">{{ t('Identical alert cooldown (minutes)') }}
                    <input v-model.number="form.repeatMinutes" type="number" min="0" max="60" required :disabled="form.processing">
                    <small class="muted">{{ t('0 keeps existing behavior. Only identical audit alerts for the same subject and channel are suppressed.') }}</small>
                    <small v-if="form.errors.repeatMinutes" class="errors">{{ form.errors.repeatMinutes }}</small>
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
.nc-rule { min-width:0; border:1px solid var(--cx-line); border-radius:.6rem; padding:.65rem; }
.nc-rule-channels { display:flex; flex-wrap:wrap; gap:.65rem 1rem; }
.nc-rule legend { max-width:100%; }
</style>
