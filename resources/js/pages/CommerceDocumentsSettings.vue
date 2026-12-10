<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, profile: Object, versions: Array, retentionYears: Number, issued: Number, usesTwoFactor: Boolean });
const form = useForm({
    legal_name: props.profile?.legal_name ?? '', address: props.profile?.address ?? '', country: props.profile?.country ?? 'DK',
    tax_id: props.profile?.tax_id ?? '', email: props.profile?.email ?? '', receipt_prefix: props.profile?.receipt_prefix ?? 'R', retention_years: props.retentionYears,
});
const asking = ref(false);
const save = () => form.post('/admin/commerce/settings/documents', { preserveScroll: true });
const date = iso => new Date(iso).toLocaleString();
</script>

<template>
    <AppShell title="Seller & documents" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Seller & documents')" :description="t('The seller identity and numbering printed on receipts. Saving adds a new version; issued receipts never change.')" />
        <Notice />
        <Panel :title="t('Seller profile')">
            <p v-if="!profile" class="cx-hint" role="status">{{ t('No seller profile yet. Receipts are issued once one is saved.') }}</p>
            <form class="dx-form" @submit.prevent="asking = true">
                <label class="cx-field"><span>{{ t('Legal name') }}</span><input v-model.trim="form.legal_name" maxlength="160" required /></label>
                <label class="cx-field"><span>{{ t('Address') }}</span><textarea v-model="form.address" rows="3" maxlength="500" required /></label>
                <div class="dx-row">
                    <label class="cx-field"><span>{{ t('Country (ISO code)') }}</span><input v-model.trim="form.country" maxlength="2" required /></label>
                    <label class="cx-field"><span>{{ t('VAT or company number') }}</span><input v-model.trim="form.tax_id" maxlength="40" /></label>
                    <label class="cx-field"><span>{{ t('Billing email') }}</span><input v-model.trim="form.email" type="email" maxlength="190" /></label>
                </div>
                <div class="dx-row">
                    <label class="cx-field"><span>{{ t('Receipt number prefix') }}</span><input v-model.trim="form.receipt_prefix" maxlength="12" pattern="[A-Z0-9\-]+" required />
                        <small>{{ t('Capital letters, digits and -. Numbers continue without gaps per prefix.') }}</small></label>
                    <label class="cx-field"><span>{{ t('Keep documents for (years)') }}</span><input v-model.number="form.retention_years" type="number" min="1" max="30" required /></label>
                </div>
                <label class="cx-check"><input type="checkbox" disabled /> {{ t('Issue legal invoices instead of receipts (locked until a legal review for your country is recorded)') }}</label>
                <small v-for="(e, k) in form.errors" :key="k" class="cx-error">{{ e }}</small>
                <div class="dx-actions"><button class="cx-btn is-primary" :disabled="form.processing">{{ t('Save seller details') }}</button></div>
            </form>
        </Panel>
        <Panel v-if="versions.length" :title="t('Versions')" :description="t(':n receipts issued so far.', { n: issued })">
            <ul class="dx-list"><li v-for="v in versions" :key="v.activeFrom">{{ v.legalName }} · {{ v.prefix }} · {{ date(v.activeFrom) }} <span class="cx-hint">({{ t(':n documents', { n: v.documents }) }})</span></li></ul>
        </Panel>
        <ReauthDialog :open="asking" url="/admin/reauthenticate" :two-factor="usesTwoFactor" @confirmed="asking = false; save()" @close="asking = false" />
    </AppShell>
</template>

<style scoped>
.dx-form { display: grid; gap: .8rem; max-width: 46rem; }
.dx-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: .75rem; }
.dx-actions { display: flex; justify-content: flex-end; }
.dx-list { display: grid; gap: .35rem; margin: 0; padding-left: 1.1rem; }
</style>
