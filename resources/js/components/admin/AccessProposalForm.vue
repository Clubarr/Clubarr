<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';

const props = defineProps({ preview: { type: Object, required: true } });

function dateInput(seconds) {
    return new Date(seconds * 1000).toISOString().slice(0, 16);
}

function timestamp(value) {
    return value ? Date.parse(value + ':00Z') / 1000 : null;
}

function kindLabel(kind) {
    if (kind === 'trial') return t('Trial period');
    if (kind === 'free_grant') return t('Free access proposal');
    if (kind === 'exception_allow') return t('Allow exception');
    return t('Deny exception');
}

function targetName(id) {
    return props.preview.targets.find(target => target.id === id)?.name ?? String(id);
}

function dateLabel(seconds) {
    return seconds === null ? t('No end date') : dateInput(seconds).replace('T', ' ') + ' UTC';
}

const form = useForm({ key: props.preview.requestKey, kind: 'free_grant', server: '', scope: '', library: '', start: dateInput(props.preview.now), end: '', offer: '', reason: '' });
const target = computed(() => props.preview.targets.find(item => item.id === form.server));
const canSave = computed(() => target.value && form.scope && (form.scope === 'all' || form.library) && form.start && form.reason.trim() && (form.kind !== 'trial' || (form.end && form.offer.trim())));

function save() {
    if (!canSave.value || form.processing) return;
    form.transform(data => ({ ...data, liveVersion: props.preview.liveVersion, start: timestamp(data.start), end: timestamp(data.end) }))
        .post(props.preview.createUrl, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.key = props.preview.requestKey;
                form.start = dateInput(props.preview.now);
            },
        });
}

const renewal = useForm({ membership: null, version: null, enabled: false, reason: '' });
function chooseRenewal(rule) {
    renewal.clearErrors();
    renewal.membership = rule.id;
    renewal.version = rule.version;
    renewal.enabled = !rule.autoRenew;
    renewal.reason = '';
}
function saveRenewal() {
    renewal.transform(data => ({ ...data, liveVersion: props.preview.liveVersion }))
        .post(props.preview.renewUrl, { preserveScroll: true, onSuccess: () => renewal.reset() });
}

const cancel = useForm({ key: '', kind: '', record: null, reason: '' });

function selectCancellation(rule) {
    cancel.clearErrors();
    cancel.key = rule.cancelKey;
    cancel.kind = rule.kind;
    cancel.record = rule.id;
    cancel.reason = '';
}

function cancelProposal() {
    if (!cancel.record || !cancel.reason.trim() || cancel.processing) return;
    cancel.transform(data => ({ ...data, liveVersion: props.preview.liveVersion })).post(props.preview.cancelUrl, { preserveScroll: true, onSuccess: () => cancel.reset() });
}
</script>

<template>
    <div class="policy-card">
        <h3>{{ t('Manual access proposals') }}</h3>
        <p v-if="preview.liveVersion"><strong>{{ t('Saving or cancelling a rule changes live server access.') }}</strong></p>
        <p v-else class="muted">{{ t('No live access changes. Proposals are saved only in shadow mode.') }}</p>
        <form v-if="preview.targets.length" class="settings-form" @submit.prevent="save">
            <label>{{ t('Rule type') }}
                <select v-model="form.kind" required>
                    <option value="free_grant">{{ kindLabel('free_grant') }}</option>
                    <option value="trial">{{ kindLabel('trial') }}</option>
                    <option value="exception_allow">{{ kindLabel('exception_allow') }}</option>
                    <option value="exception_deny">{{ kindLabel('exception_deny') }}</option>
                </select>
            </label>
            <label>{{ t('Media server') }}
                <select v-model="form.server" required @change="form.library = ''; form.scope = ''">
                    <option value="" disabled>{{ t('Select server') }}</option>
                    <option v-for="item in preview.targets" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
            </label>
            <label>{{ t('Library scope') }}
                <select v-model="form.scope" required :disabled="!target" @change="form.library = ''">
                    <option value="" disabled>{{ t('Select scope') }}</option>
                    <option value="all">{{ t('All libraries (including future libraries)') }}</option>
                    <option value="library">{{ t('One library') }}</option>
                </select>
            </label>
            <label v-if="form.scope === 'library' && target">{{ t('Library') }}
                <select v-model="form.library" required>
                    <option value="" disabled>{{ t('Select library') }}</option>
                    <option v-for="library in target.libraries" :key="library.id" :value="library.id">{{ library.name }} ({{ library.id }})</option>
                </select>
            </label>
            <label>{{ t('Start (UTC)') }} <input v-model="form.start" type="datetime-local" required></label>
            <label>{{ t(form.kind === 'trial' ? 'End (UTC)' : 'End (UTC, optional)') }} <input v-model="form.end" type="datetime-local" :required="form.kind === 'trial'"></label>
            <label v-if="form.kind === 'trial'">{{ t('Trial offer identifier') }}
                <input v-model="form.offer" required maxlength="80" pattern="[a-z0-9][a-z0-9._\-]{0,79}">
                <span class="muted">{{ t('Use the same identifier for the same offer. Each member can receive it only once.') }}</span>
            </label>
            <label>{{ t('Reason') }} <textarea v-model="form.reason" maxlength="1000" required></textarea></label>
            <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            <button type="submit" class="button secondary" :disabled="!canSave || form.processing">{{ t('Save proposal') }}</button>
        </form>
        <p v-else class="muted">{{ t('No enabled linked server is available for proposals.') }}</p>
        <p v-if="!preview.rules.length" class="muted">{{ t('No manual proposals recorded.') }}</p>
        <ul v-else class="lines">
            <li v-for="rule in preview.rules" :key="rule.kind + ':' + rule.id">
                <div>
                    <strong>{{ kindLabel(rule.isTrial ? 'trial' : rule.kind) }} · {{ targetName(rule.server) }}</strong>
                    <p>{{ rule.libraries === null ? t('All libraries') : rule.libraries.join(', ') }}</p>
                    <p class="muted">{{ dateLabel(rule.start) }} – {{ dateLabel(rule.end) }}</p>
                    <p>{{ rule.reason }}</p>
                    <p v-if="rule.isTrial">{{ t('Trial offer identifier') }}: {{ rule.offer }}</p>
                    <p v-if="rule.canRenew">{{ t(rule.autoRenew ? 'Automatic renewal enabled' : 'Automatic renewal disabled') }}</p>
                    <p v-if="rule.cancelled" class="muted">{{ t('Proposal cancelled') }}</p>
                </div>
                <button v-if="rule.canRenew && !rule.cancelled" type="button" class="button secondary" :disabled="renewal.processing" @click="chooseRenewal(rule)">{{ t(rule.autoRenew ? 'Disable automatic renewal' : 'Enable automatic renewal') }}</button>
                <button v-if="!rule.cancelled" type="button" class="button secondary" :disabled="cancel.processing" @click="selectCancellation(rule)">{{ t('Review cancellation') }}</button>
            </li>
        </ul>
        <form v-if="renewal.membership" class="settings-form" @submit.prevent="saveRenewal">
            <h4>{{ t(renewal.enabled ? 'Enable automatic renewal' : 'Disable automatic renewal') }}</h4>
            <p>{{ t('Record the member’s consent or withdrawal. No payment is collected.') }}</p>
            <label>{{ t('Reason') }} <textarea v-model="renewal.reason" required maxlength="1000"></textarea></label>
            <ul v-if="renewal.hasErrors" class="errors" role="alert"><li v-for="(error, field) in renewal.errors" :key="field">{{ error }}</li></ul>
            <div class="row-actions">
                <button type="submit" class="button secondary" :disabled="!renewal.reason.trim() || renewal.processing">{{ t('Save renewal choice') }}</button>
                <button type="button" class="button secondary" :disabled="renewal.processing" @click="renewal.reset()">{{ t('Back') }}</button>
            </div>
        </form>
        <form v-if="cancel.record" class="settings-form" @submit.prevent="cancelProposal">
            <p>{{ t(preview.liveVersion ? 'Cancelling this rule may change live server access.' : 'Cancel this proposal without modifying current access.') }} {{ kindLabel(cancel.kind) }} #{{ cancel.record }}</p>
            <label>{{ t('Cancellation reason') }} <textarea v-model="cancel.reason" required maxlength="1000"></textarea></label>
            <ul v-if="cancel.hasErrors" class="errors" role="alert"><li v-for="(error, field) in cancel.errors" :key="field">{{ error }}</li></ul>
            <div class="row-actions">
                <button type="submit" class="button secondary" :disabled="!cancel.reason.trim() || cancel.processing">{{ t('Cancel proposal') }}</button>
                <button type="button" class="button secondary" :disabled="cancel.processing" @click="cancel.reset()">{{ t('Back') }}</button>
            </div>
        </form>
    </div>
</template>
<style scoped src="../../../theme/components/admin/AccessProposalForm.css"></style>
