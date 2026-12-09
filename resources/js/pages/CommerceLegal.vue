<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, pages: Array, selection: Object,
    saveUrl: String, settingsUrl: String, reauthUrl: String, reauthenticated: Boolean, usesTwoFactor: Boolean,
    canCreateDrafts: Boolean, starterPages: Array, draftsUrl: String, websiteUrl: String,
});
const form = useForm({ ...props.selection });
const drafts = useForm({});
const documents = { terms: 'Terms of service', refund: 'Refund policy', privacy: 'Privacy policy' };
const asking = ref(false);
const action = ref(null);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);
const selectedCount = computed(() => Object.keys(documents).filter(key => props.pages.some(page => page.id === form[key])).length);
const repeated = computed(() => {
    const ids = Object.values(form.data()).filter(Boolean);
    return new Set(ids).size < ids.length;
});

function guarded(next) {
    action.value = next;
    if (Date.now() - confirmedAt.value > 9.5 * 60_000) {
        asking.value = true;
        return;
    }
    execute();
}
function execute() {
    if (action.value === 'drafts' && props.canCreateDrafts) drafts.post(props.draftsUrl, { preserveScroll: true });
    if (action.value === 'save') form.post(props.saveUrl, { preserveScroll: true });
    action.value = null;
}
function confirmed() {
    asking.value = false;
    confirmedAt.value = Date.now();
    execute();
}
function close() { asking.value = false; action.value = null; }
</script>

<template>
    <AppShell title="Legal pages" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce settings" :title="t('Legal pages')" :description="t('Choose the published pages members must accept before checkout.')">
            <Link :href="settingsUrl" class="cx-btn">{{ t('Commerce settings') }}</Link>
        </PageHeader>
        <Notice />
        <div class="legal-grid">
            <Panel :title="t('Required checkout documents')" :description="t('The accepted version is stored with each order. Changing a page requires fresh acceptance.')">
                <template #actions><span class="cx-badge">{{ selectedCount }}/3 {{ t('Selected') }}</span></template>
                <form class="cx-settings-fields" @submit.prevent="guarded('save')">
                    <p v-if="!pages.length" class="cx-hint">{{ t('Publish your legal pages under Website before configuring checkout.') }}</p>
                    <label v-for="(label, key) in documents" :key="key" class="cx-field">
                        <span>{{ t(label) }}</span>
                        <select v-model="form[key]" required :disabled="form.processing">
                            <option :value="null" disabled>{{ t('Choose a published page') }}</option>
                            <option v-for="page in pages" :key="page.id" :value="page.id">{{ page.title }}</option>
                        </select>
                        <small v-if="form.errors[key]" class="cx-error">{{ form.errors[key] }}</small>
                        <a v-if="pages.some(page => page.id === form[key])" :href="`/p/${pages.find(page => page.id === form[key]).slug}`" target="_blank" rel="noopener">{{ t('Preview') }}</a>
                    </label>
                    <p v-if="repeated" class="cx-hint" role="status">{{ t('The same page is selected more than once. Review each legal document separately before going live.') }}</p>
                    <p class="cx-hint">{{ t('Checkout is refused if a required document is missing or unpublished. The seller is responsible for the legal content.') }}</p>
                    <div class="legal-actions">
                        <button class="cx-btn is-primary" :disabled="form.processing || selectedCount !== 3">{{ t('Save legal pages') }}</button>
                    </div>
                </form>
            </Panel>
            <Panel :title="t('Prepare legal pages')" :description="t('Create editable starter drafts, then review and publish them under Website.')">
                <div class="cx-settings-fields">
                    <p class="cx-hint">{{ t('Starter drafts are unpublished placeholders, not approved legal documents. Existing pages are never overwritten.') }}</p>
                    <div v-for="page in starterPages" :key="page.slug" class="legal-draft">
                        <div><strong>{{ page.title }}</strong><p class="cx-hint">{{ page.published ? t('Published') : t('Draft') }}</p></div>
                        <Link :href="page.editUrl" class="cx-btn is-sm">{{ t('Edit') }}</Link>
                    </div>
                    <div v-if="canCreateDrafts" class="legal-actions">
                        <Link :href="websiteUrl" class="cx-btn">{{ t('Website pages') }}</Link>
                        <button type="button" class="cx-btn is-primary" :disabled="drafts.processing || starterPages.length === 3" @click="guarded('drafts')">{{ t('Create starter drafts') }}</button>
                    </div>
                    <p v-else class="cx-hint">{{ t('Ask a website administrator to create and publish the required documents.') }}</p>
                </div>
            </Panel>
        </div>
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="close" />
    </AppShell>
</template>

<style scoped>
.legal-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 25rem), 1fr)); gap: 1rem; align-items: start; }
.legal-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .5rem; }
.legal-draft { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .65rem 0; border-bottom: 1px solid var(--cx-line); }
.legal-draft p { margin: .2rem 0 0; }
@media (max-width: 600px) { .legal-actions > * { flex: 1 1 auto; } }
</style>
