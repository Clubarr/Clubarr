<script setup>
import { Link } from '@inertiajs/vue3';
import { Copy, Plus, Server, Users } from 'lucide-vue-next';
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
                <Server :size="16" aria-hidden="true" />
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
            <button v-if="template.ready && canCreate" type="button" class="cx-btn is-primary" @click="$emit('use', template.id)"><Plus :size="15" aria-hidden="true" />Use template</button>
            <Link :href="template.edit" class="cx-btn">Edit template</Link>
            <button v-if="template.ready && canCreate" type="button" class="cx-btn" @click="$emit('duplicate', template.id)"><Copy :size="15" aria-hidden="true" />Duplicate</button>
            <button v-if="template.ready && canBulk" type="button" class="cx-btn" @click="$emit('bulk', template.id)"><Users :size="15" aria-hidden="true" />Bulk invite</button>
        </div>
    </article>
</template>

<style scoped>
.cx-template-card { display: flex; flex-direction: column; min-width: 0; gap: .75rem; border: 1px solid var(--cx-line); border-radius: var(--cx-radius); background: var(--cx-surface); padding: .9rem; overflow-wrap: anywhere; }
.cx-template-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .5rem; }
.cx-template-head > * { min-width: 0; max-width: 100%; }
.cx-template-head .text-link { font-weight: 700; }
.cx-template-head :deep(.cx-status) { white-space: normal; }
.cx-template-issues { border-left: 3px solid var(--cx-warn); padding-inline-start: .65rem; color: var(--cx-warn); font-size: .8rem; }
.cx-template-servers { display: grid; gap: .4rem; }
.cx-template-servers > div { display: flex; align-items: flex-start; gap: .5rem; background: var(--cx-surface-2); border-radius: .45rem; padding: .5rem; min-width: 0; }
.cx-template-servers svg { flex-shrink: 0; }
.cx-template-servers > div > div { min-width: 0; }
.cx-template-facts { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
.cx-template-facts dt { color: var(--cx-muted); font-size: .78rem; }
.cx-template-facts dd { margin: 0; font-size: .88rem; font-weight: 600; }
.cx-template-details summary { cursor: pointer; color: var(--cx-muted); font-size: .8rem; }
.cx-template-actions { margin-top: auto; }
.cx-template-actions .cx-btn { min-height: 2.5rem; max-width: 100%; white-space: normal; }
</style>
