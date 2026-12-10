<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, products: Array,
    configurable: Boolean, reauthUrl: String, reauthenticated: Boolean, usesTwoFactor: Boolean,
});
const form = useForm({ capacity: null });
const selected = ref(null);
const asking = ref(false);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);
function edit(product) {
    selected.value = product;
    form.capacity = product.capacity;
    form.clearErrors();
}
function save() {
    if (!selected.value || !props.configurable) return;
    if (Date.now() - confirmedAt.value > 9.5 * 60_000) {
        asking.value = true;
        return;
    }
    form.post(selected.value.saveUrl, { preserveScroll: true, onSuccess: () => { selected.value = null; } });
}
function confirmed() {
    asking.value = false;
    confirmedAt.value = Date.now();
    save();
}
</script>

<template>
    <AppShell title="Capacity" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Capacity')" :description="t('Monitor and configure product capacity limits.')" />
        <Notice />
        <Panel :title="t('Product capacity')" :description="t('Reservations hold units until payment or expiry. Existing limits remain enforced when configuration is disabled.')">
            <p v-if="!configurable" class="cx-hint">{{ t('Capacity configuration is disabled. Enable CLUBARR_COMMERCE_CAPACITY on the server to change limits.') }}</p>
            <div class="cx-table-wrap" role="region" tabindex="0" :aria-label="t('Capacity')">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Product') }}</th><th>{{ t('Limit') }}</th><th>{{ t('Used') }}</th><th>{{ t('Reserved') }}</th><th>{{ t('Available') }}</th><th>{{ t('Actions') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="product in products" :key="product.id">
                            <td>{{ product.name }}</td>
                            <td>{{ product.capacity ?? t('Unlimited') }}</td>
                            <td>{{ product.used }}</td><td>{{ product.reserved }}</td>
                            <td>
                                <template v-if="product.capacity !== null">
                                    <meter v-if="product.capacity > 0" :max="product.capacity" :value="product.used + product.reserved" :aria-label="t('Occupied capacity')" />
                                    {{ product.capacity - product.used - product.reserved }}
                                </template>
                                <template v-else>{{ t('Unlimited') }}</template>
                            </td>
                            <td><button class="cx-btn" :disabled="!configurable || form.processing" @click="edit(product)">{{ t('Set limit') }}</button></td>
                        </tr>
                        <tr v-if="!products.length"><td colspan="6">{{ t('No products yet.') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </Panel>
        <form v-if="selected" class="cx-settings-layout" @submit.prevent="save">
            <Panel :title="t('Set product capacity')" :description="selected.name">
                <label class="cx-field">
                    <span>{{ t('Maximum units') }}</span>
                    <input v-model.number="form.capacity" type="number" :min="selected.used + selected.reserved" max="2147483647" required>
                    <small v-if="form.errors.capacity" class="cx-error">{{ form.errors.capacity }}</small>
                </label>
                <p class="cx-hint">{{ t('New limits on products with previous orders require reconciliation. Limits cannot be reduced below occupied units.') }}</p>
            </Panel>
            <div class="cx-settings-actions">
                <button type="button" class="cx-btn" :disabled="form.processing" @click="selected = null">{{ t('Cancel') }}</button>
                <button class="cx-btn is-primary" :disabled="form.processing || !configurable">{{ t('Save capacity') }}</button>
            </div>
        </form>
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="asking = false" />
    </AppShell>
</template>
