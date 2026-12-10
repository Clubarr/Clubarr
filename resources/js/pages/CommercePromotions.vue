<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, promotions: Array, products: Array, canManage: Boolean, currency: String });
const blank = () => ({ name: '', kind: 'percent', value: 10, applies_to: [], audience: 'all', starts_at: '', ends_at: '', max_redemptions: '', per_customer_limit: 1, generate: 0, codes: '' });
const form = useForm(blank());
const editing = ref(null);
const codeForm = useForm({ generate: 0, codes: '' });
const addingCodesTo = ref(null);
const unsupported = computed(() => props.products.filter(p => !p.supported && (form.applies_to.length === 0 || form.applies_to.includes(p.id))));
const local = iso => (iso ? iso.slice(0, 16) : '');
const date = iso => (iso ? new Date(iso).toLocaleDateString() : '—');
const label = p => (p.kind === 'percent' ? `${p.value} %` : `${(p.value / 100).toFixed(2)} ${p.currency}`);
const productName = id => props.products.find(p => p.id === id)?.name ?? `#${id}`;

function edit(p) {
    editing.value = p.id;
    Object.assign(form, { name: p.name, kind: p.kind, value: p.kind === 'fixed' ? p.value / 100 : p.value, applies_to: [...p.appliesTo], audience: p.audience,
        starts_at: local(p.startsAt), ends_at: local(p.endsAt), max_redemptions: p.max ?? '', per_customer_limit: p.perCustomer ?? '', generate: 0, codes: '' });
}
function reset() { editing.value = null; form.defaults(blank()); form.reset(); form.clearErrors(); }
function save() {
    const opts = { preserveScroll: true, onSuccess: reset };
    editing.value ? form.put(`/admin/commerce/promotions/${editing.value}`, opts) : form.post('/admin/commerce/promotions', opts);
}
const toggle = p => router.post(`/admin/commerce/promotions/${p.id}/active`, { active: !p.active }, { preserveScroll: true });
const deactivate = c => router.post(`/admin/commerce/promotion-codes/${c.id}/deactivate`, {}, { preserveScroll: true });
function addCodes() { codeForm.post(`/admin/commerce/promotions/${addingCodesTo.value}/codes`, { preserveScroll: true, onSuccess: () => { addingCodesTo.value = null; codeForm.reset(); } }); }
</script>

<template>
    <AppShell title="Promotions" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Promotions')" :description="t('Discount codes for one-time purchases. Every discount is computed on the server and saved with the order.')" />
        <nav class="cx-tabs" :aria-label="t('Products')">
            <Link class="cx-tab" href="/admin/commerce/products">{{ t('Products') }}</Link>
            <span class="cx-tab" aria-current="page">{{ t('Promotions') }}</span>
        </nav>
        <Notice />
        <Panel :title="t('Campaigns')">
            <p v-if="!promotions.length" class="cx-hint">{{ t('No promotions yet.') }}</p>
            <div v-else class="cx-table-wrap" role="region" tabindex="0" :aria-label="t('Promotions')">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Name') }}</th><th>{{ t('Discount') }}</th><th>{{ t('Codes') }}</th><th>{{ t('Audience') }}</th><th>{{ t('Valid') }}</th><th>{{ t('Used / cap') }}</th><th>{{ t('Status') }}</th><th v-if="canManage"></th></tr></thead>
                    <tbody>
                        <tr v-for="p in promotions" :key="p.id">
                            <td>{{ p.name }}<div v-if="p.appliesTo.length" class="cx-hint">{{ p.appliesTo.map(productName).join(', ') }}</div>
                                <div v-for="r in p.revenue" :key="r.currency" class="cx-hint">{{ t(':uses paid orders · :total :currency', { uses: r.uses, total: r.total, currency: r.currency }) }}</div></td>
                            <td>{{ label(p) }}</td>
                            <td><span v-for="c in p.codes" :key="c.id" class="pr-code" :class="{ 'is-off': !c.active }"><code>{{ c.code }}</code>
                                <button v-if="canManage && c.active" type="button" class="pr-x" :aria-label="t('Deactivate :code', { code: c.code })" @click="deactivate(c)">×</button></span>
                                <button v-if="canManage" type="button" class="cx-btn" @click="addingCodesTo = p.id">{{ t('Add codes') }}</button></td>
                            <td>{{ p.audience === 'new_customers' ? t('New customers') : t('Everyone') }}<div v-if="p.perCustomer" class="cx-hint">{{ t(':n per member', { n: p.perCustomer }) }}</div></td>
                            <td>{{ date(p.startsAt) }} – {{ date(p.endsAt) }}</td>
                            <td>{{ p.used }} / {{ p.max ?? '∞' }}</td>
                            <td><span class="cx-badge">{{ p.active ? t('Active') : t('Off') }}</span></td>
                            <td v-if="canManage" class="pr-actions"><button type="button" class="cx-btn" @click="edit(p)">{{ t('Edit') }}</button>
                                <button type="button" class="cx-btn" @click="toggle(p)">{{ p.active ? t('Turn off') : t('Turn on') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form v-if="addingCodesTo" class="pr-form" @submit.prevent="addCodes">
                <label class="cx-field"><span>{{ t('Generate codes') }}</span><input v-model.number="codeForm.generate" type="number" min="0" max="500" /></label>
                <label class="cx-field"><span>{{ t('Or enter codes (one per line)') }}</span><textarea v-model="codeForm.codes" rows="3" /></label>
                <small v-if="codeForm.errors.codes" class="cx-error">{{ codeForm.errors.codes }}</small>
                <div class="pr-actions"><button type="button" class="cx-btn" @click="addingCodesTo = null">{{ t('Cancel') }}</button><button class="cx-btn is-primary" :disabled="codeForm.processing">{{ t('Add codes') }}</button></div>
            </form>
        </Panel>
        <Panel v-if="canManage" :title="editing ? t('Edit promotion') : t('New promotion')" :description="t('Earlier orders keep the discount they got; edits only affect new checkouts.')">
            <form class="pr-form" @submit.prevent="save">
                <label class="cx-field"><span>{{ t('Name') }}</span><input v-model.trim="form.name" maxlength="120" required /></label>
                <div class="pr-row">
                    <label class="cx-field"><span>{{ t('Type') }}</span><select v-model="form.kind"><option value="percent">{{ t('Percent') }}</option><option value="fixed">{{ t('Fixed amount (:currency)', { currency }) }}</option></select></label>
                    <label class="cx-field"><span>{{ t('Value') }}</span><input v-model="form.value" type="number" :step="form.kind === 'percent' ? 1 : 0.01" :min="form.kind === 'percent' ? 1 : 0.01" :max="form.kind === 'percent' ? 100 : undefined" required /></label>
                </div>
                <fieldset class="cx-field pr-products"><legend>{{ t('Eligible products (none selected = all)') }}</legend>
                    <label v-for="p in products" :key="p.id" class="cx-check"><input v-model="form.applies_to" type="checkbox" :value="p.id" /> {{ p.name }}
                        <span v-if="!p.supported" class="cx-hint">({{ t('subscription: not supported yet, refused at checkout') }})</span></label>
                </fieldset>
                <p v-if="unsupported.length" class="cx-hint" role="status">{{ t('Codes are refused at checkout for: :products.', { products: unsupported.map(p => p.name).join(', ') }) }}</p>
                <div class="pr-row">
                    <label class="cx-field"><span>{{ t('Audience') }}</span><select v-model="form.audience"><option value="all">{{ t('Everyone') }}</option><option value="new_customers">{{ t('New customers only') }}</option></select></label>
                    <label class="cx-field"><span>{{ t('Valid from') }}</span><input v-model="form.starts_at" type="datetime-local" /></label>
                    <label class="cx-field"><span>{{ t('Valid until') }}</span><input v-model="form.ends_at" type="datetime-local" /></label>
                </div>
                <div class="pr-row">
                    <label class="cx-field"><span>{{ t('Total cap (empty = no cap)') }}</span><input v-model="form.max_redemptions" type="number" min="1" /></label>
                    <label class="cx-field"><span>{{ t('Per member (empty = no limit)') }}</span><input v-model="form.per_customer_limit" type="number" min="1" /></label>
                </div>
                <div v-if="!editing" class="pr-row">
                    <label class="cx-field"><span>{{ t('Generate codes') }}</span><input v-model.number="form.generate" type="number" min="0" max="500" /></label>
                    <label class="cx-field"><span>{{ t('Or enter codes (one per line)') }}</span><textarea v-model="form.codes" rows="2" /></label>
                </div>
                <small v-for="(e, k) in form.errors" :key="k" class="cx-error">{{ e }}</small>
                <div class="pr-actions"><button v-if="editing" type="button" class="cx-btn" @click="reset">{{ t('Cancel') }}</button>
                    <button class="cx-btn is-primary" :disabled="form.processing">{{ editing ? t('Save promotion') : t('Create promotion') }}</button></div>
            </form>
        </Panel>
    </AppShell>
</template>

<style scoped>
.pr-form { display: grid; gap: .8rem; max-width: 46rem; margin-top: .75rem; }
.pr-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: .75rem; }
.pr-products { display: grid; gap: .35rem; border: 0; padding: 0; margin: 0; }
.pr-actions { display: flex; flex-wrap: wrap; gap: .4rem; justify-content: flex-end; }
.pr-code { display: inline-flex; align-items: center; gap: .15rem; margin: 0 .35rem .25rem 0; }
.pr-code.is-off code { text-decoration: line-through; opacity: .6; }
.pr-x { border: 0; background: none; color: inherit; cursor: pointer; padding: 0 .2rem; font-size: 1rem; line-height: 1; }
</style>
