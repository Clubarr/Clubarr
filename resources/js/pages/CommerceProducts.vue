<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    currency: String, currencyLocked: Boolean, storefrontOpen: Boolean, canEdit: Boolean, newProductId: String,
    lines: Array, products: Array, templates: Array, groups: Array, options: Object, images: Array, categories: Array,
});
const page = usePage();
const tab = ref('products');
const productTabs = { products: 'Products', lines: 'Product lines' };
const tabKeys = Object.keys(productTabs);

function navigateTabs(event) {
    const index = tabKeys.indexOf(tab.value);
    const next = {
        ArrowLeft: (index + tabKeys.length - 1) % tabKeys.length,
        ArrowRight: (index + 1) % tabKeys.length,
        Home: 0,
        End: tabKeys.length - 1,
    }[event.key];
    if (next === undefined) return;

    event.preventDefault();
    tab.value = tabKeys[next];
    event.currentTarget.querySelectorAll('[role="tab"]')[next].focus();
}

const base = '/admin/commerce';
const kindLabels = { access: 'Access pass', subscription: 'Subscription', credits: 'Request credits', invitation: 'Invitation', gift_invitation: 'Gift invitation' };
const visibilityLabels = { public: 'Public', members: 'Members only', hidden: 'Hidden' };
const lineName = id => props.lines.find(l => l.id === id)?.name;

const blank = () => ({ kind: 'access', name: '', description: '', visible: 'members', product_line_id: null, rank: 0, sort: 0, credits: null,
    invitation_template_id: null, audience: 'all', max_per_member: null, groups: [], active: true, image_key: '', category: '', featured: false });
const search = ref('');
const stateFilter = ref('current');
const categoryFilter = ref('');
const filteredProducts = computed(() => (props.products ?? []).filter(p => {
    const q = search.value.trim().toLocaleLowerCase();
    const text = [p.name, p.description, p.category, t(kindLabels[p.kind])].filter(Boolean).join(' ').toLocaleLowerCase();
    const state = p.archived ? 'archived' : (p.active ? 'published' : 'draft');
    return (!q || text.includes(q)) && (!categoryFilter.value || p.category === categoryFilter.value)
        && (stateFilter.value === 'all' || (stateFilter.value === 'current' ? !p.archived : stateFilter.value === state));
}));
function resetFilters() { search.value = ''; stateFilter.value = 'current'; categoryFilter.value = ''; }

const productForm = useForm(blank());
const editing = ref(null); // public id while editing, 'new' while creating
const steps = ['Type and basics', 'Presentation', 'Delivery and product line', 'Who can buy', 'Review'];
const step = ref(0);
function startNew() { productForm.defaults({ ...blank(), active: false }); productForm.reset(); productForm.clearErrors(); step.value = 0; editing.value = 'new'; }
function startEdit(p) { productForm.defaults({ ...blank(), ...p, groups: [...p.groups], image_key: p.image_key ?? '', category: p.category ?? '' }); productForm.reset(); productForm.clearErrors(); step.value = 0; editing.value = p.id; }
function saveProduct() {
    // Jump to the first step with an error, so it is never hidden.
    const fieldsByStep = [['kind', 'name', 'description'], ['image_key', 'category', 'visible'], ['credits', 'invitation_template_id', 'product_line_id', 'rank'], ['audience', 'groups', 'max_per_member']];
    const done0 = { onError: errors => { const i = fieldsByStep.findIndex(f => f.some(k => errors[k])); if (i >= 0) step.value = i; } };
    const creating = editing.value === 'new';
    const done = { preserveScroll: true, onSuccess: result => {
        editing.value = null;
        if (!creating) return;
        const product = result.props.products?.find(p => p.id === result.props.newProductId && !p.archived);
        if (!product) return;
        resetFilters();
        startPrice(product);
        nextTick(() => document.getElementById('product-price-' + product.id)?.scrollIntoView({ block: 'center', behavior: 'instant' }));
    } };
    Object.assign(done, done0);
    editing.value === 'new' ? productForm.post(`${base}/products`, done) : productForm.put(`${base}/products/${editing.value}`, done);
}

const priceFor = ref(null);
const priceForm = useForm({ amount: '', tax_mode: 'inclusive', interval: 'month', interval_count: 1, trial_days: 0, access_days: 30 });
function startPrice(p) { priceForm.reset(); priceForm.clearErrors(); priceFor.value = p; }
function savePrice() {
    const p = priceFor.value;
    const data = { amount: priceForm.amount, tax_mode: priceForm.tax_mode };
    if (p.kind === 'subscription') Object.assign(data, { interval: priceForm.interval, interval_count: priceForm.interval_count, trial_days: priceForm.trial_days });
    if (p.kind === 'access') data.access_days = priceForm.access_days;
    priceForm.transform(() => data).post(`${base}/products/${p.id}/prices`, { preserveScroll: true, onSuccess: () => { priceFor.value = null; } });
}
function term(price) {
    if (price.interval) return t(price.interval_count > 1 ? 'every :n :unit' : 'per :unit', { n: price.interval_count, unit: t(price.interval) }) + (price.trial_days ? ' · ' + t(':n-day trial', { n: price.trial_days }) : '');
    return price.access_days ? t(':n days of access', { n: price.access_days }) : t('one-time');
}

const confirm = ref(null); // { title, url, body }
const busy = ref(false);
function ask(title, url, body) { confirm.value = { title, url, body }; }
function run() { busy.value = true; router.post(confirm.value.url, {}, { preserveScroll: true, onFinish: () => { busy.value = false; confirm.value = null; } }); }

const lineForm = useForm({ name: '', sort: 0 });
function addLine() { lineForm.post(`${base}/product-lines`, { preserveScroll: true, onSuccess: () => lineForm.reset() }); }
const activeLines = computed(() => props.lines.filter(l => !l.archived));
function toggleStorefront() { router.post(`${base}/storefront`, { open: !props.storefrontOpen }, { preserveScroll: true }); }
</script>

<template>
    <AppShell title="Products" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" title="Products" description="What the shop sells. Prices never change once created: add a new price and deactivate the old one." />
        <Notice />
        <p v-if="page.flash.problem" class="cx-error" role="alert">{{ page.flash.problem }}</p>

        <Panel :title="t('Storefront')">
            <p>
                <strong class="cx-badge">{{ storefrontOpen ? t('Open') : t('Closed') }}</strong>
                {{ storefrontOpen ? t('The storefront is requested open. Check readiness before accepting purchases.') : t('No new purchases. Existing orders and renewals are still handled.') }}
                <span class="cx-hint"> · {{ t('Shop currency') }}: {{ currency }}<template v-if="currencyLocked"> ({{ t('locked') }})</template></span>
            </p>
            <button v-if="canEdit" type="button" class="cx-btn" @click="toggleStorefront">{{ storefrontOpen ? t('Close storefront') : t('Open storefront') }}</button>
        </Panel>

        <div class="pb-navigation">
            <div class="cx-tabs" role="tablist" :aria-label="t('Products')" @keydown="navigateTabs">
                <button v-for="(label, key) in productTabs" :id="`product-tab-${key}`" :key="key" type="button" role="tab"
                    :aria-selected="tab === key" :aria-controls="`product-panel-${key}`" :tabindex="tab === key ? 0 : -1"
                    class="cx-tab" @click="tab = key">{{ t(label) }}</button>
            </div>
            <Link class="cx-tab" href="/admin/commerce/promotions">{{ t('Promotions') }}</Link>
        </div>

        <div id="product-panel-products" role="tabpanel" aria-labelledby="product-tab-products" tabindex="0" :hidden="tab !== 'products'" class="pb-panel">
            <div v-if="canEdit && editing === null" class="pb-actions"><button type="button" class="cx-btn is-primary" @click="startNew">{{ t('New product') }}</button></div>

            <Panel v-if="editing !== null" :title="editing === 'new' ? t('New product') : t('Edit product')">
                <form @submit.prevent="saveProduct">
                    <ol class="pb-steps" :aria-label="t('Steps')">
                        <li v-for="(label, i) in steps" :key="label"><button type="button" class="cx-tab" :aria-current="step === i ? 'step' : null" @click="step = i">{{ i + 1 }}. {{ t(label) }}</button></li>
                    </ol>
                    <div v-show="step === 0" class="cx-settings-fields">
                        <label class="cx-field"><span>{{ t('Type') }}</span>
                        <select v-model="productForm.kind" :disabled="editing !== 'new'"><option v-for="k in options.kinds" :key="k" :value="k">{{ t(kindLabels[k]) }}</option></select>
                        <small v-if="editing !== 'new'" class="cx-hint">{{ t('The type cannot change. Create a new product instead.') }}</small>
                    </label>
                        <label class="cx-field"><span>{{ t('Name') }}</span><input v-model="productForm.name" required maxlength="120"><small v-if="productForm.errors.name" class="cx-error">{{ productForm.errors.name }}</small></label>
                        <label class="cx-field"><span>{{ t('Description') }}</span><textarea v-model="productForm.description" maxlength="2000" rows="3" /></label>
                    </div>
                    <div v-show="step === 1" class="cx-settings-fields">
                        <label class="cx-field"><span>{{ t('Picture') }}</span>
                        <select v-model="productForm.image_key"><option value="">{{ t('None') }}</option><option v-for="img in images" :key="img.key" :value="img.key">{{ img.name }}</option></select>
                        <small class="cx-hint">{{ t('Upload pictures under Website → Pictures.') }}</small>
                        <small v-if="productForm.errors.image_key" class="cx-error">{{ productForm.errors.image_key }}</small>
                    </label>
                        <label class="cx-field"><span>{{ t('Category (optional)') }}</span><input v-model="productForm.category" maxlength="60" list="commerce-categories">
                        <datalist id="commerce-categories"><option v-for="c in categories" :key="c" :value="c" /></datalist></label>
                        <label class="cx-check"><input v-model="productForm.featured" type="checkbox"> {{ t('Featured in the store') }}</label>
                        <label class="cx-field"><span>{{ t('Visible to') }}</span><select v-model="productForm.visible"><option v-for="v in options.visibility" :key="v" :value="v">{{ t(visibilityLabels[v]) }}</option></select></label>
                    </div>
                    <div v-show="step === 2" class="cx-settings-fields">
                        <label v-if="productForm.kind === 'credits'" class="cx-field"><span>{{ t('Credits') }}</span><input v-model.number="productForm.credits" type="number" min="1" max="100000"><small v-if="productForm.errors.credits" class="cx-error">{{ productForm.errors.credits }}</small></label>
                        <label v-if="['invitation', 'gift_invitation'].includes(productForm.kind)" class="cx-field"><span>{{ t('Invitation template') }}</span>
                        <select v-model="productForm.invitation_template_id"><option :value="null">{{ t('Choose…') }}</option><option v-for="tpl in templates" :key="tpl.id" :value="tpl.id">{{ tpl.label }}</option></select>
                        <small v-if="!templates.length" class="cx-hint">{{ t('Create an invitation template under Invitations first.') }}</small>
                        <small v-if="productForm.errors.invitation_template_id" class="cx-error">{{ productForm.errors.invitation_template_id }}</small>
                    </label>
                        <label class="cx-field"><span>{{ t('Product line') }}</span>
                        <select v-model="productForm.product_line_id"><option :value="null">{{ t('None') }}</option><option v-for="l in activeLines" :key="l.id" :value="l.id">{{ l.name }}</option></select>
                    </label>
                        <label v-if="productForm.product_line_id" class="cx-field"><span>{{ t('Tier rank (higher is a bigger plan)') }}</span><input v-model.number="productForm.rank" type="number" min="0" max="1000"></label>
                        <p v-if="!['credits', 'invitation', 'gift_invitation'].includes(productForm.kind) && !lines.length" class="cx-hint">{{ t('Nothing to set for this type. Product lines group plans you want members to compare.') }}</p>
                    </div>
                    <div v-show="step === 3" class="cx-settings-fields">
                        <label class="cx-field"><span>{{ t('Who may buy') }}</span>
                        <select v-model="productForm.audience"><option value="all">{{ t('Everyone it is visible to') }}</option><option value="new">{{ t('New members only') }}</option><option value="existing">{{ t('Existing members only') }}</option></select>
                    </label>
                        <label v-if="groups.length" class="cx-field"><span>{{ t('Only these member groups (optional)') }}</span>
                        <select v-model="productForm.groups" multiple><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                    </label>
                        <label class="cx-field"><span>{{ t('Limit per member (optional)') }}</span><input v-model.number="productForm.max_per_member" type="number" min="1" max="1000"></label>
                    </div>
                    <div v-show="step === 4" class="cx-settings-fields">
                        <p class="cx-hint">{{ t('Preview of the store card. After saving a draft, continue directly to its first price.') }}</p>
                        <article class="pb-preview">
                            <p class="cx-hint">{{ t(kindLabels[productForm.kind]) }}<template v-if="productForm.category"> · {{ productForm.category }}</template></p>
                            <strong>{{ productForm.name || t('Untitled product') }}</strong>
                            <p v-if="productForm.description">{{ productForm.description }}</p>
                            <p class="cx-hint">{{ t(visibilityLabels[productForm.visible]) }}<template v-if="productForm.featured"> · {{ t('Featured') }}</template></p>
                        </article>
                        <label v-if="editing !== 'new'" class="cx-check"><input v-model="productForm.active" type="checkbox"> {{ t('Active') }}</label>
                    </div>
                    <div class="pb-actions">
                        <button type="button" class="cx-btn" @click="editing = null">{{ t('Cancel') }}</button>
                        <button v-if="step > 0" type="button" class="cx-btn" @click="step--">{{ t('Back') }}</button>
                        <button v-if="step < steps.length - 1" type="button" class="cx-btn is-primary" :disabled="!productForm.name" @click="step++">{{ t('Next') }}</button>
                        <button v-else class="cx-btn is-primary" :disabled="productForm.processing">{{ editing === 'new' ? t('Save draft and add price') : t('Save product') }}</button>
                    </div>
                </form>
            </Panel>

            <div v-if="products.length" class="pb-filters">
                <label class="cx-field"><span>{{ t('Search products') }}</span><input v-model="search" type="search" :placeholder="t('Name, type or category')"></label>
                <label class="cx-field"><span>{{ t('Status') }}</span><select v-model="stateFilter">
                    <option value="current">{{ t('Current products') }}</option><option value="draft">{{ t('Draft') }}</option>
                    <option value="published">{{ t('Published') }}</option><option value="archived">{{ t('Archived') }}</option><option value="all">{{ t('All') }}</option>
                </select></label>
                <label v-if="categories?.length" class="cx-field"><span>{{ t('Category') }}</span><select v-model="categoryFilter"><option value="">{{ t('All') }}</option><option v-for="category in categories" :key="category" :value="category">{{ category }}</option></select></label>
                <button type="button" class="cx-btn" @click="resetFilters">{{ t('Reset filters') }}</button>
            </div>
            <p v-if="!products.length" class="cx-hint">{{ t('No products yet.') }}</p>
            <p v-else-if="!filteredProducts.length" role="status" class="cx-hint">{{ t('No products match these filters.') }}</p>
            <Panel v-for="p in filteredProducts" :key="p.id" :title="p.name" :description="p.description">
                <p class="cx-hint">
                    {{ t(kindLabels[p.kind]) }} · {{ t(visibilityLabels[p.visible]) }}<template v-if="p.product_line_id"> · {{ lineName(p.product_line_id) }} ({{ t('rank') }} {{ p.rank }})</template>
                    <template v-if="p.credits"> · {{ p.credits }} {{ t('credits') }}</template>
                    · <strong>{{ p.archived ? t('Archived') : (p.active ? t('Published') : t('Draft')) }}</strong>
                </p>
                <p v-if="!p.archived" class="cx-hint" role="status">
                    <strong class="cx-badge">{{ p.deliveryReady ? t('Ready to sell') : (p.checkoutReady ? t('Checkout ready, delivery not available') : t('Not for sale')) }}</strong>
                    <template v-for="r in p.readiness" :key="r.code"> · {{ r.message }}</template>
                </p>
                <div v-if="p.prices.length" class="cx-table-wrap" role="region" tabindex="0" :aria-label="t('Prices') + ': ' + p.name"><table class="cx-table">
                    <thead><tr><th>{{ t('Price') }}</th><th>{{ t('Term') }}</th><th>{{ t('Tax') }}</th><th>{{ t('Status') }}</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="price in p.prices" :key="price.id">
                            <td>{{ price.amount }} {{ price.currency }}</td><td>{{ term(price) }}</td><td>{{ t(price.tax_mode) }}</td>
                            <td>{{ price.active ? t('Active') : t('Inactive') }}</td>
                            <td><button v-if="canEdit && price.active" type="button" class="cx-btn" @click="ask(t('Deactivate price?'), `${base}/prices/${price.id}/deactivate`, t('The price stays on earlier orders. It cannot be reactivated; add a new price instead.'))">{{ t('Deactivate') }}</button></td>
                        </tr>
                    </tbody>
                </table></div>
                <p v-else class="cx-hint">{{ t('No prices yet.') }}</p>

                <form v-if="priceFor?.id === p.id" :id="'product-price-' + p.id" class="cx-settings-fields" @submit.prevent="savePrice">
                    <h3>{{ t('Price and billing period') }}</h3>
                    <p class="cx-hint">{{ t('Adding a price does not publish the product. Review it before publishing.') }}</p>
                    <label class="cx-field"><span>{{ t('Amount') }} ({{ currency }})</span><input v-model="priceForm.amount" inputmode="decimal" required maxlength="20"><small v-if="priceForm.errors.amount" class="cx-error">{{ priceForm.errors.amount }}</small></label>
                    <label class="cx-field"><span>{{ t('Tax') }}</span><select v-model="priceForm.tax_mode"><option v-for="m in options.taxModes" :key="m" :value="m">{{ t(m) }}</option></select></label>
                    <template v-if="p.kind === 'subscription'">
                        <label class="cx-field"><span>{{ t('Billed every') }}</span><input v-model.number="priceForm.interval_count" type="number" min="1" max="12"></label>
                        <label class="cx-field"><span>{{ t('Period') }}</span><select v-model="priceForm.interval"><option v-for="i in options.intervals" :key="i" :value="i">{{ t(i) }}</option></select><small v-if="priceForm.errors.interval" class="cx-error">{{ priceForm.errors.interval }}</small></label>
                        <label class="cx-field"><span>{{ t('Trial days') }}</span><input v-model.number="priceForm.trial_days" type="number" min="0" max="365"></label>
                    </template>
                    <label v-if="p.kind === 'access'" class="cx-field"><span>{{ t('Days of access') }}</span><input v-model.number="priceForm.access_days" type="number" min="1" max="3650"><small v-if="priceForm.errors.access_days" class="cx-error">{{ priceForm.errors.access_days }}</small></label>
                    <small v-if="priceForm.errors.product" class="cx-error">{{ priceForm.errors.product }}</small>
                    <div class="pb-actions">
                        <button type="button" class="cx-btn" @click="priceFor = null">{{ t('Cancel') }}</button>
                        <button class="cx-btn is-primary" :disabled="priceForm.processing">{{ t('Add price') }}</button>
                    </div>
                </form>

                <div v-if="canEdit && !p.archived && priceFor?.id !== p.id" class="pb-actions">
                    <button type="button" class="cx-btn" :class="{ 'is-primary': !p.active }" @click="router.post(`${base}/products/${p.id}/publish`, { active: !p.active }, { preserveScroll: true })">{{ p.active ? t('Unpublish') : t('Publish') }}</button>
                    <button type="button" class="cx-btn" @click="startEdit(p)">{{ t('Edit') }}</button>
                    <button type="button" class="cx-btn" @click="startPrice(p)">{{ t('Add price') }}</button>
                    <button type="button" class="cx-btn is-ghost pb-danger" @click="ask(t('Archive product?'), `${base}/products/${p.id}/archive`, t('Archived products and their prices are kept for earlier orders but can no longer be sold.'))">{{ t('Archive') }}</button>
                </div>
            </Panel>
        </div>

        <div id="product-panel-lines" role="tabpanel" aria-labelledby="product-tab-lines" tabindex="0" :hidden="tab !== 'lines'" class="pb-panel">
            <Panel :title="t('Product lines')" :description="t('A line groups plans of one family, such as Basic and Premium. A member has at most one active plan per line; changes take effect at renewal.')">
                <div v-if="lines.length" class="cx-table-wrap" role="region" tabindex="0" :aria-label="t('Product lines')"><table class="cx-table">
                    <thead><tr><th>{{ t('Name') }}</th><th>{{ t('Status') }}</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="l in lines" :key="l.id">
                            <td>{{ l.name }}</td><td>{{ l.archived ? t('Archived') : t('Active') }}</td>
                            <td><button v-if="canEdit && !l.archived" type="button" class="cx-btn" @click="ask(t('Archive product line?'), `${base}/product-lines/${l.id}/archive`, t('Existing products keep it; it cannot be chosen for new products.'))">{{ t('Archive') }}</button></td>
                        </tr>
                    </tbody>
                </table></div>
                <form v-if="canEdit" class="cx-settings-fields" @submit.prevent="addLine">
                    <label class="cx-field"><span>{{ t('New product line') }}</span><input v-model="lineForm.name" required maxlength="100"><small v-if="lineForm.errors.name" class="cx-error">{{ lineForm.errors.name }}</small></label>
                    <div class="pb-actions"><button class="cx-btn is-primary" :disabled="lineForm.processing">{{ t('Add product line') }}</button></div>
                </form>
            </Panel>
        </div>

        <ConfirmDialog :open="!!confirm" :title="confirm?.title" :confirm-label="t('Confirm')" danger :busy="busy" @confirm="run" @close="confirm = null">
            <p>{{ confirm?.body }}</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped>
/* .cx-tab is styled for links; reset the browser's button chrome on this page's tabs and steps. */
button.cx-tab { border: 0; background: none; font: inherit; cursor: pointer; }
.pb-navigation { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem; }
.pb-navigation .cx-tabs { min-width: 0; }
.pb-navigation .cx-tab { min-height: 2.75rem; }
.pb-navigation .cx-tab:focus-visible { outline-offset: -2px; }
.pb-navigation .cx-tab[aria-selected="true"] { color: var(--cx-text); box-shadow: inset 0 -2px 0 var(--cx-accent); }
.pb-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; align-items: end; }
.pb-filters > .cx-btn { justify-self: start; }
.pb-panel:not([hidden]) { display: grid; gap: 1rem; }
.pb-steps { display: flex; flex-wrap: wrap; gap: .15rem; margin: 0 0 1rem; padding: 0; list-style: none; border-bottom: 1px solid var(--cx-line); }
.pb-steps .cx-tab[aria-current="step"] { color: var(--cx-text); box-shadow: inset 0 -2px 0 var(--cx-accent); }
.pb-preview { display: grid; gap: .3rem; max-width: 22rem; padding: .9rem 1rem; border: 1px solid var(--cx-line); border-radius: .6rem; }
.pb-preview p { margin: 0; }
/* Compact, right-aligned actions; the destructive one is quiet and asks first (UX-06). */
.pb-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .5rem; margin-top: .75rem; }
.pb-actions > .cx-btn { width: auto; }
.pb-danger { color: var(--cx-fail); }
.pb-danger:hover { background: color-mix(in srgb, var(--cx-fail) 10%, transparent); color: var(--cx-fail); }
</style>
