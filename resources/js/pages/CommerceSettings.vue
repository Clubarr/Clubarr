<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    mode: String, obligations: Array, values: Object, currencies: Array, reauthenticated: Boolean, saveUrl: String, reauthUrl: String, usesTwoFactor: Boolean,
});
const page = usePage();
const form = useForm({ ...props.values });
const asking = ref(false);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);

const modes = {
    off: ['Off', 'Commerce has never been turned on. Nothing is sold and members see nothing.'],
    active: ['Active', 'The storefront is open and members can buy.'],
    storefront_closed: ['Storefront closed', 'No new purchases. Existing orders, renewals, refunds and documents are still handled.'],
    disabled: ['Turned off', 'Commerce is off. Earlier documents stay available.'],
};
const status = computed(() => modes[props.mode] ?? modes.off);

function save() {
    // The server checks this too; asking first saves a failed request.
    if (Date.now() - confirmedAt.value > 9.5 * 60_000) { asking.value = true; return; }
    form.post(props.saveUrl, { preserveScroll: true, onSuccess: () => { confirmedAt.value = Date.now(); } });
}
function confirmed() { asking.value = false; confirmedAt.value = Date.now(); save(); }
</script>

<template>
    <AppShell title="Commerce settings" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" title="Commerce settings" description="Turn Commerce on, choose the shop currency and open or close the storefront." />
        <Notice />
        <p v-if="page.flash.problem" class="cx-error" role="alert">{{ page.flash.problem }}</p>

        <Panel :title="t('Status')">
            <p><strong class="cx-badge" :data-mode="mode">{{ t(status[0]) }}</strong> {{ t(status[1]) }}</p>
            <ul v-if="obligations.length" class="cx-list">
                <li v-for="item in obligations" :key="item">{{ item }}</li>
            </ul>
        </Panel>

        <form class="cx-settings-layout" @submit.prevent="save">
            <Panel :title="t('General & storefront')" :description="t('Payment gateways, tax and seller details follow in the next steps of 1.1.')">
                <div class="cx-settings-fields">
                    <label class="cx-check">
                        <input v-model="form.commerce_enabled" type="checkbox" :disabled="form.processing"> {{ t('Turn on Commerce') }}
                    </label>
                    <small v-if="form.errors.commerce_enabled" class="cx-error">{{ form.errors.commerce_enabled }}</small>

                    <label class="cx-field">
                        <span>{{ t('Shop currency') }}</span>
                        <select v-model="form.commerce_currency" :disabled="form.processing || !form.commerce_enabled" :required="form.commerce_enabled">
                            <option value="">{{ t('Choose…') }}</option>
                            <option v-for="code in currencies" :key="code" :value="code">{{ code }}</option>
                        </select>
                        <small class="cx-hint">{{ t('One currency for the shop. It cannot be changed once something has been sold.') }}</small>
                        <small v-if="form.errors.commerce_currency" class="cx-error">{{ form.errors.commerce_currency }}</small>
                    </label>

                    <label class="cx-check">
                        <input v-model="form.commerce_storefront_open" type="checkbox" :disabled="form.processing || !form.commerce_enabled"> {{ t('Storefront open for new purchases') }}
                    </label>
                </div>
            </Panel>
            <div class="cx-settings-actions">
                <button class="cx-btn is-primary" :disabled="form.processing">{{ t('Save Commerce settings') }}</button>
            </div>
        </form>

        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="asking = false" />
    </AppShell>
</template>
