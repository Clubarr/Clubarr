<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, pages: Array, selection: Object,
    saveUrl: String, settingsUrl: String, reauthUrl: String, reauthenticated: Boolean, usesTwoFactor: Boolean,
});
const form = useForm({ ...props.selection });
const documents = { terms: 'Terms of service', refund: 'Refund policy', privacy: 'Privacy policy' };
const asking = ref(false);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);

function save() {
    if (Date.now() - confirmedAt.value > 9.5 * 60_000) {
        asking.value = true;
        return;
    }
    form.post(props.saveUrl, { preserveScroll: true });
}
function confirmed() {
    asking.value = false;
    confirmedAt.value = Date.now();
    save();
}
</script>

<template>
    <AppShell title="Legal pages" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce settings" :title="t('Legal pages')" :description="t('Choose the published pages members must accept before checkout.')">
            <Link :href="settingsUrl" class="cx-btn">{{ t('Commerce settings') }}</Link>
        </PageHeader>
        <Notice />
        <form class="cx-settings-layout" @submit.prevent="save">
            <Panel :title="t('Required checkout documents')" :description="t('The accepted version is stored with each order. Changing a page requires fresh acceptance.')">
                <p v-if="!pages.length" class="cx-hint">{{ t('Publish your legal pages under Website before configuring checkout.') }}</p>
                <div class="cx-settings-fields">
                    <label v-for="(label, key) in documents" :key="key" class="cx-field">
                        <span>{{ t(label) }}</span>
                        <select v-model="form[key]" required :disabled="form.processing">
                            <option :value="null" disabled>{{ t('Choose a published page') }}</option>
                            <option v-for="page in pages" :key="page.id" :value="page.id">{{ page.title }}</option>
                        </select>
                        <small v-if="form.errors[key]" class="cx-error">{{ form.errors[key] }}</small>
                    </label>
                </div>
                <p class="cx-hint">{{ t('Checkout is refused if a required document is missing or unpublished. The seller is responsible for the legal content.') }}</p>
            </Panel>
            <div class="cx-settings-actions"><button class="cx-btn is-primary" :disabled="form.processing || !pages.length">{{ t('Save legal pages') }}</button></div>
        </form>
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="asking = false" />
    </AppShell>
</template>
