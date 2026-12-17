<script setup>
import { useForm } from '@inertiajs/vue3';
import { Globe, ShieldAlert, SlidersHorizontal, Trash2 } from '../../theme/icons.js';
import AppShell from '../components/AppShell.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import SecurityNav from '../components/admin/SecurityNav.vue';
import { mark, t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, settings: Object, saveUrl: String });
const s = props.settings;
const form = useForm({ geo: s.geo, autoSanctions: s.autoSanctions, maskIps: s.maskIps, ipDays: s.ipDays, deviceDays: s.deviceDays, eventDays: s.eventDays, sharing: { ...s.sharing } });
const SHARING = [
    ['threshold', mark('Risk score that opens a case (0-100)')], ['networks_7d', mark('Networks in 7 days')], ['devices_30d', mark('Devices in 30 days')],
    ['country_changes_7d', mark('Country changes in 7 days')], ['travel_km', mark('Impossible travel: distance (km)')], ['travel_kmh', mark('Impossible travel: speed (km/h)')],
    ['activity_factor', mark('Activity compared with normal (times)')], ['violations_14d', mark('Violations in 14 days')],
];
const save = () => form.post(props.saveUrl, { preserveScroll: true });
</script>

<template>
    <AppShell :title="t('Security settings')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Security')" :title="t('Security settings')" :description="t('Sanctions, geolocation, privacy and how sharing is detected.')" />
            <SecurityNav :urls="urls" active="settings" />
            <Notice />
            <form class="security-settings-form" @submit.prevent="save">
                <Panel :title="t('Automatic sanctions')" :icon="ShieldAlert">
                    <div class="cx-notice is-warn security-settings-notice">
                        <strong>{{ t('This switch lets Clubarr suspend or revoke members without you.') }}</strong>
                        <p>{{ t('A suspension or revocation needs all of: this switch, the policy\'s own "Allow sanctions", and by default your approval. New policies start in monitor mode, which only watches. Sharing cases never sanction anyone automatically.') }}</p>
                    </div>
                    <label class="cx-check security-settings-space"><input v-model="form.autoSanctions" type="checkbox"> <strong>{{ t('Allow automatic sanctions') }}</strong></label>
                    <small v-if="form.errors.autoSanctions" class="cx-error" role="alert">{{ form.errors.autoSanctions }}</small>
                </Panel>

                <Panel :title="t('Geolocation')" :icon="Globe">
                    <p>{{ t('Optional, local and country-level. It is imprecise: VPNs, mobile networks and company networks can show the wrong country. Nothing is sent outside Clubarr.') }}</p>
                    <p>{{ t('Import a free country file (DB-IP Lite country, or IP2Location LITE DB1) with:') }} <code>php artisan clubarr:geo-import /config/geo/&lt;file&gt;.csv</code></p>
                    <p>{{ t('Imported ranges: :count', { count: settings.geoRows }) }}</p>
                    <label class="cx-check"><input v-model="form.geo" type="checkbox" :disabled="!settings.geoRows && !form.geo"> {{ t('Use geolocation') }}</label>
                    <small v-if="!settings.geoRows" class="cx-hint security-settings-hint">{{ t('Turning it on needs an imported file first.') }}</small>
                    <small v-if="form.errors.geo" class="cx-error" role="alert">{{ form.errors.geo }}</small>
                </Panel>

                <Panel :title="t('Privacy')" :icon="Trash2">
                    <label class="cx-check"><input v-model="form.maskIps" type="checkbox"> {{ t('Mask IP addresses until an admin reveals them (revealing is logged)') }}</label>
                    <div class="cx-form-grid security-settings-space">
                        <label class="cx-field">{{ t('Keep IP addresses (days)') }}<input v-model.number="form.ipDays" type="number" min="1" max="3650" required><small v-if="form.errors.ipDays" class="cx-error" role="alert">{{ form.errors.ipDays }}</small></label>
                        <label class="cx-field">{{ t('Keep device history (days)') }}<input v-model.number="form.deviceDays" type="number" min="1" max="3650" required><small v-if="form.errors.deviceDays" class="cx-error" role="alert">{{ form.errors.deviceDays }}</small></label>
                        <label class="cx-field">{{ t('Keep security events (days)') }}<input v-model.number="form.eventDays" type="number" min="1" max="3650" required><small v-if="form.errors.eventDays" class="cx-error" role="alert">{{ form.errors.eventDays }}</small></label>
                    </div>
                </Panel>

                <Panel :title="t('Sharing detection')" :description="t('One signal is never proof. A case opens only at the score and with two or more signals, and it is a suspicion for you to review.')" :icon="SlidersHorizontal">
                    <div class="cx-form-grid">
                        <label v-for="[key, label] in SHARING" :key="key" class="cx-field">{{ t(label) }}<input v-model.number="form.sharing[key]" type="number" min="0" :max="key === 'threshold' ? 100 : 100000" required><small v-if="form.errors['sharing.' + key]" class="cx-error" role="alert">{{ form.errors['sharing.' + key] }}</small></label>
                    </div>
                    <small v-if="form.errors.sharing" class="cx-error" role="alert">{{ form.errors.sharing }}</small>
                </Panel>
                <div class="cx-actions"><button class="cx-btn is-primary" :disabled="form.processing || !form.isDirty">{{ t('Save settings') }}</button><button type="button" class="cx-btn" :disabled="form.processing || !form.isDirty" @click="form.reset(); form.clearErrors()">{{ t('Reset unsaved changes') }}</button></div>
            </form>
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminSecuritySettings.css"></style>
