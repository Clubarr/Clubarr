<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, rates: Array, today: String,
    saveUrl: String, settingsUrl: String, reauthUrl: String, reauthenticated: Boolean, usesTwoFactor: Boolean,
});
const form = useForm({ country: '', rate_percent: '', label: '', active_from: props.today, active_to: '' });
const endForm = useForm({ active_to: '' });
const endDates = reactive({});
const ending = ref(null);
const asking = ref(false);
const confirmedAt = ref(props.reauthenticated ? Date.now() : 0);
let pendingAction = null;

function sensitive(action) {
    if (Date.now() - confirmedAt.value > 9.5 * 60_000) {
        pendingAction = action;
        asking.value = true;
        return;
    }
    action();
}
function confirmed() {
    asking.value = false;
    confirmedAt.value = Date.now();
    const action = pendingAction;
    pendingAction = null;
    action?.();
}
function close() { asking.value = false; pendingAction = null; }
function save() {
    sensitive(() => form.post(props.saveUrl, {
        preserveScroll: true, onSuccess: () => form.reset(),
    }));
}
function end(rate) {
    ending.value = rate.id;
    endForm.active_to = endDates[rate.id] ?? '';
    sensitive(() => endForm.post(rate.endUrl, { preserveScroll: true, onSuccess: () => { delete endDates[rate.id]; endForm.reset(); } }));
}
</script>

<template>
    <AppShell title="Tax settings" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce settings" :title="t('Tax settings')" :description="t('Manage dated flat tax rates for prices excluding tax.')">
            <Link :href="settingsUrl" class="cx-btn">{{ t('Commerce settings') }}</Link>
        </PageHeader>
        <Notice />
        <Panel :title="t('Tax rates')" :description="t('Rates apply only to exclusive prices without an external tax calculation. Inclusive prices are not increased. Missing or overlapping rates prevent exclusive checkout.')">
            <p class="cx-hint">{{ t('Clubarr does not determine your legal tax obligations. Confirm the applicable rates and registration requirements before accepting payments.') }}</p>
            <div class="cx-table-wrap" role="region" tabindex="0" :aria-label="t('Tax')">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Country') }}</th><th>{{ t('Label') }}</th><th>{{ t('Rate') }}</th><th>{{ t('From (inclusive)') }}</th><th>{{ t('Until (exclusive)') }}</th><th>{{ t('Actions') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="rate in rates" :key="rate.id">
                            <td>{{ rate.country }}</td><td>{{ rate.label }}</td><td>{{ rate.rate_percent }}%</td>
                            <td>{{ rate.active_from }}</td><td>{{ rate.active_to ?? t('Open-ended') }}</td>
                            <td>
                                <form v-if="!rate.active_to" class="cx-actions" @submit.prevent="end(rate)">
                                    <label class="cx-field">
                                        <span>{{ t('End date') }}</span>
                                        <input v-model="endDates[rate.id]" type="date" :min="today" required :disabled="endForm.processing">
                                        <small v-if="ending === rate.id && endForm.errors.active_to" class="cx-error">{{ endForm.errors.active_to }}</small>
                                    </label>
                                    <button class="cx-btn" :disabled="endForm.processing || form.processing">{{ t('End rate') }}</button>
                                </form>
                            </td>
                        </tr>
                        <tr v-if="!rates.length"><td colspan="6">{{ t('No tax rates configured.') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </Panel>
        <form class="cx-settings-layout" @submit.prevent="save">
            <Panel :title="t('Add a tax rate')" :description="t('To change a rate, end the existing period and create a new rate. Order snapshots are not changed.')">
                <div class="cx-settings-fields">
                    <label class="cx-field"><span>{{ t('Country code (two letters)') }}</span><input v-model="form.country" required maxlength="2" placeholder="DK"><small v-if="form.errors.country" class="cx-error">{{ form.errors.country }}</small></label>
                    <label class="cx-field"><span>{{ t('Tax rate (%)') }}</span><input v-model="form.rate_percent" inputmode="decimal" placeholder="25.00" required maxlength="6"><small v-if="form.errors.rate_percent" class="cx-error">{{ form.errors.rate_percent }}</small></label>
                    <label class="cx-field"><span>{{ t('Label') }}</span><input v-model="form.label" required maxlength="100"><small v-if="form.errors.label" class="cx-error">{{ form.errors.label }}</small></label>
                    <label class="cx-field"><span>{{ t('From (inclusive)') }}</span><input v-model="form.active_from" type="date" required><small v-if="form.errors.active_from" class="cx-error">{{ form.errors.active_from }}</small></label>
                    <label class="cx-field"><span>{{ t('Until (exclusive, optional)') }}</span><input v-model="form.active_to" type="date"><small v-if="form.errors.active_to" class="cx-error">{{ form.errors.active_to }}</small></label>
                </div>
            </Panel>
            <div class="cx-settings-actions"><button class="cx-btn is-primary" :disabled="form.processing || endForm.processing">{{ t('Add rate') }}</button></div>
        </form>
        <ReauthDialog :open="asking" :url="reauthUrl" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="close" />
    </AppShell>
</template>
