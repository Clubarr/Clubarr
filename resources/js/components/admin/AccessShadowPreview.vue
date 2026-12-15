<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';
import AccessProposalForm from './AccessProposalForm.vue';

const props = defineProps({ preview: { type: Object, required: true } });
const importForm = useForm({});
const review = useForm({ revision: '' });
const activation = useForm({ revision: '', pins: {}, confirmed: false });
watch(() => props.preview.reviewRevision, () => activation.reset());
function saveCheckpoint() {
    review.revision = props.preview.reviewRevision;
    review.post(props.preview.checkpointUrl, { preserveScroll: true });
}
function activateMember() {
    activation.revision = props.preview.reviewRevision;
    activation.post(props.preview.activationUrl, { preserveScroll: true, onSuccess: () => activation.reset() });
}
function importMember() {
    importForm.post(props.preview.importUrl, { preserveScroll: true });
}

function blockerLabel(code) {
    switch (code) {
        case 'legacy_changed': return t('Saved access changed since the import.');
        case 'member_blocked': return t('Membership is suspended or paused.');
        case 'no_accounts': return t('No linked server accounts.');
        case 'unresolved_group_policy': return t('Group policy requires review.');
        case 'unmapped_server': return t('A proposed grant has no linked server.');
        case 'account_blocked': return t('A server account is not active or is paused.');
        case 'unknown_account_scope': return t('Server identity, library scope or enabled status requires review.');
        case 'empty_active_scope': return t('An active account has an empty library selection.');
        case 'scope_mismatch': return t('Saved and proposed access differ.');
        case 'expired_active_account': return t('An expired membership still has an active account.');
        case 'invalid_access_data': return t('Stored access data is invalid.');
        case 'not_imported': return t('No access snapshot has been imported.');
        default: return code;
    }
}

function scopeText(scope) {
    if (scope.all) {
        return scope.excluded.length ? t('All libraries except :libraries', { libraries: scope.excluded.join(', ') }) : t('All libraries');
    }
    return scope.libraries.length ? scope.libraries.join(', ') : t('No libraries');
}

function nextBoundary(seconds) {
    return seconds === null ? t('None recorded') : new Date(seconds * 1000).toISOString();
}
</script>

<template>
    <details class="server-observation" open>
        <summary>{{ t('Access Engine preview') }} · {{ !preview.imported ? t('Not imported') : (preview.liveVersion ? t('Access Engine active') : (preview.ready ? t('Scopes match') : t('Review required'))) }}</summary>
        <form v-if="!preview.imported" class="settings-form" @submit.prevent="importMember">
            <p>{{ t('Import the current access as a review snapshot. This does not change server access.') }}</p>
            <ul v-if="importForm.hasErrors" class="errors" role="alert"><li v-for="(error, field) in importForm.errors" :key="field">{{ error }}</li></ul>
            <button type="submit" class="button secondary" :disabled="importForm.processing">{{ t('Import current access') }}</button>
        </form>
        <template v-else>
        <p v-if="preview.liveVersion">{{ t('Access Engine is authoritative. The comparison below uses the original import.') }}</p>
        <p v-else class="muted">{{ t('Read-only comparison of saved rights. Existing access management remains active. Matching scopes do not authorize a transition or confirm remote access.') }}</p>
        <ul v-if="preview.blockers.length" class="difference">
            <li v-for="blocker in preview.blockers" :key="blocker">{{ blockerLabel(blocker) }}</li>
        </ul>
        <div v-for="account in preview.accounts" :key="account.server_id" class="policy-card">
            <h3>{{ account.name }}</h3>
            <dl class="server-facts">
                <div><dt>{{ t('Saved scope') }}</dt><dd>{{ scopeText(account.legacy) }}</dd></div>
                <div><dt>{{ t('Proposed scope') }}</dt><dd>{{ scopeText(account.resolved) }}</dd></div>
                <div><dt>{{ t('Comparison') }}</dt><dd>{{ account.matches ? t('Scopes match') : t('Review required') }}</dd></div>
                <div><dt>{{ t('Next possible change (UTC)') }}</dt><dd>{{ nextBoundary(account.resolved.next_at) }}</dd></div>
            </dl>
        </div>
        <div v-if="!preview.liveVersion" class="policy-card">
            <h3>{{ t('Activate Access Engine') }}</h3>
            <p v-if="!preview.engineEnabled">{{ t('Access Engine is disabled. Set CLUBARR_ACCESS_ENGINE=true in the container configuration and restart Clubarr.') }}</p>
            <p v-if="!preview.canCheckpoint">{{ t('Resolve access differences before activation.') }}</p>
            <form v-else class="settings-form" @submit.prevent="saveCheckpoint">
                <ul v-if="review.hasErrors" class="errors" role="alert"><li v-for="(error, field) in review.errors" :key="field">{{ error }}</li></ul>
                <button type="submit" class="button secondary" :disabled="review.processing || preview.checkpointReady">{{ t(preview.checkpointReady ? 'Review saved' : 'Save reviewed access') }}</button>
            </form>
            <p v-if="preview.pinTargets.some(target => !target.supported)">{{ t('Activation currently supports Jellyfin and Emby only, with every linked server enabled.') }}</p>
            <form v-if="preview.canActivate" class="settings-form" @submit.prevent="activateMember">
                <p>{{ t('Enter each independently verified server system ID. Activation changes authority, not current rights.') }}</p>
                <label v-for="target in preview.pinTargets" :key="target.id">{{ target.name }} · {{ t('Server system ID') }}
                    <input v-model="activation.pins[target.id]" required maxlength="255">
                </label>
                <label><input v-model="activation.confirmed" type="checkbox" required> {{ t('I have backed up the configuration and database, stopped other access writers and independently checked server identities and rights.') }}</label>
                <ul v-if="activation.hasErrors" class="errors" role="alert"><li v-for="(error, field) in activation.errors" :key="field">{{ error }}</li></ul>
                <button type="submit" class="button secondary" :disabled="!activation.confirmed || activation.processing">{{ t('Activate Access Engine') }}</button>
            </form>
        </div>
        <AccessProposalForm v-if="preview.createUrl" :preview="preview" />
        </template>
    </details>
</template>

<style scoped src="../../../theme/components/admin/AccessShadowPreview.css"></style>
