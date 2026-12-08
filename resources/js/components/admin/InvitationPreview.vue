<script setup>
import { computed } from 'vue';
import { Ticket, Server, ShieldCheck } from 'lucide-vue-next';
import { builderPayload, libraryDescription } from '../../support/invitationBuilder.js';

const props = defineProps({ draft: Object, media: Array, restricted: Object, siteName: String, timeZone: String, groups: Array, wizards: Array, requestsEnabled: Boolean, kind: String });
const data = computed(() => builderPayload(props.draft, props.kind, props.requestsEnabled));
const servers = computed(() => data.value.servers.map(choice => {
    const server = props.media.find(item => item.id === choice.id);
    return { id: choice.id, name: server?.name ?? 'Unavailable server', type: server?.type, libraries: libraryDescription(choice, server, props.restricted[choice.id]) };
}));
function choiceName(options, id, fallback) {
    if (!id) return fallback;
    return options.find(item => String(item.id) === String(id))?.name ?? 'Unavailable selection';
}
</script>

<template>
    <div class="cx-invite-preview">
        <section class="cx-preview-card" aria-label="Recipient preview">
            <div class="cx-preview-head"><Ticket :size="28" aria-hidden="true" /><span class="cx-eyebrow">Recipient preview · draft</span><h3>Welcome to {{ siteName }}</h3><p class="cx-hint">You’re invited!</p></div>
            <p v-if="data.greeting" class="cx-preview-greeting">{{ data.greeting }}</p>
            <p v-else class="cx-hint">No custom welcome message.</p>
            <div class="cx-preview-servers">
                <div v-for="server in servers" :key="server.id"><Server :size="16" aria-hidden="true" /><div><strong>{{ server.name }}</strong><p class="cx-hint">{{ server.type }} · {{ server.libraries }}</p></div></div>
            </div>
            <p class="cx-hint">Preview only. No account or invitation link has been created. Actual join screens use the active site theme and onboarding guide.</p>
        </section>
        <section class="cx-preview-card" aria-label="Access review">
            <h3><ShieldCheck :size="18" aria-hidden="true" /> Access review</h3>
            <dl class="cx-preview-facts">
                <dt>Label</dt><dd>{{ data.label || 'Unnamed invitation' }}</dd>
                <dt>Type</dt><dd>{{ data.template ? 'Reusable template' : kind === 'single' ? 'Single-use link' : 'Shareable link' }}</dd>
                <template v-if="!data.template"><dt>Redeem by</dt><dd>{{ data.expires_at ? data.expires_at.replace('T', ' ') + ' ' + timeZone : 'No expiry' }}</dd></template>
                <dt>Redemptions</dt><dd>{{ data.max_uses ?? 'Unlimited' }}</dd>
                <dt>Member access</dt><dd>{{ data.access_days ? data.access_days + ' days' : 'No end date' }}</dd>
                <dt>Simultaneous streams</dt><dd>{{ data.max_streams ?? 'Unlimited' }}</dd>
                <dt>Requests</dt><dd>{{ data.seerr_access ? (data.request_limit ?? 'Unlimited') + ' per week' : 'Not included' }}</dd>
                <dt>Member group</dt><dd>{{ choiceName(groups, data.member_group_id, 'None') }}</dd>
                <dt>Onboarding guide</dt><dd>{{ choiceName(wizards, data.wizard_bundle_id, 'Standard steps') }}</dd>
                <template v-if="!data.template"><dt>Delivery</dt><dd>{{ [data.send_to ? 'Email: ' + data.send_to : '', data.send_discord ? 'Discord: ' + data.send_discord : ''].filter(Boolean).join(' · ') || 'Copy or share after creation' }}</dd></template>
            </dl>
            <p v-if="data.max_uses === null || (!data.template && data.expires_at === null)" class="cx-preview-warning">Review unlimited redemptions or link expiry carefully. Anyone with a usable link may attempt to redeem it.</p>
        </section>
    </div>
</template>

<style scoped>
.cx-invite-preview { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; min-width: 0; }
.cx-preview-card { border: 1px solid var(--cx-line); border-radius: var(--cx-radius); background: var(--cx-surface); padding: 1rem; min-width: 0; display: grid; align-content: start; gap: .65rem; overflow-wrap: anywhere; }
.cx-preview-head { display: grid; justify-items: center; text-align: center; gap: .4rem; border-bottom: 1px solid var(--cx-line); padding-bottom: .85rem; }
.cx-preview-head > svg { color: var(--cx-accent); }
.cx-preview-card h3 { display: flex; align-items: center; gap: .45rem; }
.cx-preview-greeting { white-space: pre-wrap; }
.cx-preview-servers { display: grid; gap: .45rem; }
.cx-preview-servers > div { display: flex; align-items: flex-start; gap: .5rem; border: 1px solid var(--cx-line); border-radius: .5rem; padding: .6rem; }
.cx-preview-servers svg { flex-shrink: 0; }
.cx-preview-servers > div > div { min-width: 0; }
.cx-preview-facts { margin: 0; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr); gap: .45rem; font-size: .82rem; }
.cx-preview-facts dt { color: var(--cx-muted); }
.cx-preview-facts dd { margin: 0; font-weight: 600; }
.cx-preview-warning { color: var(--cx-warn); font-size: .8rem; }
@media (max-width: 720px) { .cx-invite-preview { grid-template-columns: minmax(0, 1fr); } }
</style>
