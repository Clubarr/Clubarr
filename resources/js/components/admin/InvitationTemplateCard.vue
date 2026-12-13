<script setup>
import { Link } from '@inertiajs/vue3';
import { Copy, Plus, Server, Users } from '../../../theme/icons.js';
import StatusBadge from './StatusBadge.vue';

defineProps({ template: { type: Object, required: true }, canCreate: Boolean, canBulk: Boolean, requestsEnabled: Boolean, groups: { type: Array, default: () => [] }, wizards: { type: Array, default: () => [] } });
defineEmits(['use', 'duplicate', 'bulk']);
function nameOf(items, id, fallback) {
    return id ? items.find(item => String(item.id) === String(id))?.name ?? 'Unavailable selection' : fallback;
}
</script>

<template>
    <article class="cx-template-card">
        <header class="cx-template-head">
            <Link :href="template.edit" class="text-link">{{ template.name }}</Link>
            <StatusBadge :status="template.ready ? 'ok' : 'warn'" :label="template.ready ? 'Ready to use' : 'Needs attention'" />
        </header>
        <div v-if="template.issues.length" class="cx-template-issues" role="note"><p v-for="issue in template.issues" :key="issue">{{ issue }}</p></div>
        <div class="cx-template-servers">
            <div v-for="(server, index) in template.servers" :key="index">
                <Server data-icon-role="action" aria-hidden="true" />
                <div><strong>{{ server.name }}</strong><p class="cx-hint">{{ server.type }}{{ server.enabled ? '' : ' · Disabled' }}</p>
                    <p class="cx-hint">{{ server.all ? 'All libraries' : server.libraries.join(', ') || 'No available selected libraries' }}<template v-if="server.missing"> · {{ server.missing }} unavailable</template></p>
                </div>
            </div>
            <p v-if="!template.servers.length" class="cx-hint">No assigned servers</p>
        </div>
        <dl class="cx-template-facts">
            <div><dt>Member access</dt><dd>{{ template.rules.access_days ? template.rules.access_days + ' days' : 'No end date' }}</dd></div>
            <div><dt>Redemptions</dt><dd>{{ template.rules.max_uses ?? 'Unlimited' }}</dd></div>
            <div><dt>Streams</dt><dd>{{ template.rules.max_streams ?? 'Unlimited' }}</dd></div>
            <div><dt>Requests</dt><dd>{{ !template.rules.seerr_access ? 'Not included' : !requestsEnabled ? 'Not configured' : (template.rules.request_limit ?? 'Unlimited') + ' per week' }}</dd></div>
        </dl>
        <details class="cx-template-details">
            <summary>Group and onboarding</summary>
            <p class="cx-hint">Member group: {{ nameOf(groups, template.rules.member_group_id, 'None') }}</p>
            <p class="cx-hint">Onboarding guide: {{ nameOf(wizards, template.rules.wizard_bundle_id, 'Standard steps') }}</p>
        </details>
        <div class="cx-actions cx-template-actions">
            <button v-if="template.ready && canCreate" type="button" class="cx-btn is-primary" @click="$emit('use', template.id)"><Plus data-icon-role="inline" aria-hidden="true" />Use template</button>
            <Link :href="template.edit" class="cx-btn">Edit template</Link>
            <button v-if="template.ready && canCreate" type="button" class="cx-btn" @click="$emit('duplicate', template.id)"><Copy data-icon-role="inline" aria-hidden="true" />Duplicate</button>
            <button v-if="template.ready && canBulk" type="button" class="cx-btn" @click="$emit('bulk', template.id)"><Users data-icon-role="inline" aria-hidden="true" />Bulk invite</button>
        </div>
    </article>
</template>

<style scoped src="../../../theme/components/admin/InvitationTemplateCard.css"></style>
