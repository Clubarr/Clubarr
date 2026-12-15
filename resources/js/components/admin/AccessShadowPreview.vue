<script setup>
import { t } from '../../support/i18n.js';
import AccessProposalForm from './AccessProposalForm.vue';

defineProps({ preview: { type: Object, required: true } });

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
    <details class="server-observation">
        <summary>{{ t('Access Engine preview') }} · {{ preview.ready ? t('Scopes match') : t('Review required') }}</summary>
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
        <AccessProposalForm v-if="preview.createUrl" :preview="preview" />
    </details>
</template>

<style scoped src="../../../theme/components/admin/AccessShadowPreview.css"></style>
