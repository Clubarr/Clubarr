<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { shallowRef, watch } from 'vue';
import { previewMail } from '../support/notificationCenter.js';
import { t } from '../support/i18n.js';
import AdminSectionNav from '../components/AdminSectionNav.vue';
import AdminSettingFields from '../components/AdminSettingFields.vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import SettingsActions from '../components/admin/SettingsActions.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, mailLinks: Array, groups: Array, saveUrl: String });
const page = usePage();
const form = shallowRef();
watch(() => props.current, () => {
    form.value = useForm({ action: 'save', ...Object.fromEntries(props.groups.flatMap(group => group.fields.map(field => [field.id, field.value]))) });
}, { immediate: true });

function save(action) {
    form.value.action = action;
    form.value.post(props.saveUrl, {
        preserveScroll: true,
        onSuccess: () => props.groups.flatMap(group => group.fields).filter(field => field.secret).forEach(field => { form.value[field.id] = ''; }),
    });
}
</script>

<template>
    <AppShell :title="current === 'mail' ? 'Mail settings' : 'Mail texts'" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Mail" :title="current === 'mail' ? 'Mail settings' : 'Mail texts'" description="Manage delivery, mailbox access and message templates." />
        <AdminSectionNav :links="mailLinks" :current="current" label="Mail administration" />
        <Notice />
        <p v-if="page.flash.problem" class="cx-error" role="alert">{{ page.flash.problem }}</p>
        <form class="cx-settings-layout" @submit.prevent="save('save')">
            <Panel v-for="group in groups" :key="group.title" :title="group.title" :description="group.help">
                <div class="cx-settings-fields">
                    <AdminSettingFields :fields="group.fields" :form="form" :disabled="form.processing" />
                    <details v-if="group.previewVars" class="cx-mail-preview">
                        <summary>{{ t('Preview with sample data') }}</summary>
                        <p class="cx-hint">{{ t('Preview only. No message is sent.') }}</p>
                        <strong>{{ previewMail(form[group.fields[0].id], group.fields[0].placeholder, group.previewVars) }}</strong>
                        <p class="mail-preview-body">{{ previewMail(form[group.fields[1].id], group.fields[1].placeholder, group.previewVars) }}</p>
                    </details>
                    <button v-if="group.action" class="cx-btn" type="button" :disabled="form.processing" @click="save(group.action)">
                        {{ group.action === 'smtp' ? 'Save and send me a test mail' : 'Save and test mailbox' }}
                    </button>
                </div>
            </Panel>
            <SettingsActions :label="current === 'mail' ? 'Save mail settings' : 'Save mail texts'" :processing="form.processing" :errors="form.errors" />
        </form>
    </AppShell>
</template>



<style scoped src="../../theme/pages/AdminMailSettings.css"></style>
