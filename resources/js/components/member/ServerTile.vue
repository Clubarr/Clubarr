<script setup>
import { ArrowUpRight, Play } from 'lucide-vue-next';
import { computed } from 'vue';
import { t } from '../../support/i18n.js';
import MxStatus from './MxStatus.vue';

// One media server account: how it stands and the one thing to do next.
const props = defineProps({ account: { type: Object, required: true } });

const hint = computed(() => ({
    pending: props.account.kind === 'plex' ? t('Accept the invitation in Plex to start watching.') : t('Finish setting up your account on this server.'),
    inactive: t('Your access here is paused. Check your membership.'),
    unavailable: t('This server is not available right now.'),
}[props.account.status] ?? (props.account.username ? t('Signed in as :name', { name: props.account.username }) : props.account.type)));
</script>

<template>
    <article class="mx-card mx-server" :class="`is-${account.status}`">
        <div class="mx-server-head">
            <div class="mx-server-name">
                <h3>{{ account.name }}</h3>
                <span class="mx-muted mx-small">{{ account.type }}</span>
            </div>
            <MxStatus :status="account.status" />
        </div>
        <p class="mx-muted mx-small">{{ hint }}</p>
        <div class="mx-server-actions">
            <a v-if="account.watch" class="mx-btn mx-btn-primary mx-btn-small" :href="account.watch" target="_blank" rel="noopener noreferrer">
                <Play :size="16" aria-hidden="true" />{{ t('Watch on :server', { server: account.name }) }}<span class="mx-sr"> {{ t('(opens in a new tab)') }}</span>
            </a>
            <a v-else-if="account.status === 'pending' && account.kind === 'plex'" class="mx-btn mx-btn-primary mx-btn-small"
                href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer">
                {{ t('Open Plex invitations') }}<ArrowUpRight :size="16" aria-hidden="true" />
            </a>
            <a v-else-if="account.status === 'pending'" class="mx-btn mx-btn-primary mx-btn-small" :href="account.setup">{{ t('Finish setup') }}</a>
            <a v-else class="mx-btn mx-btn-small" :href="account.setup">{{ t('See details') }}</a>
        </div>
    </article>
</template>

<style scoped>
.mx-server { min-width: 0; overflow-wrap: anywhere; display: grid; gap: .7rem; align-content: start; border-top: 3px solid var(--mx-line); }
.mx-server.is-active { border-top-color: var(--mx-accent-text); }
.mx-server-actions .mx-btn { min-height: max(2.75rem, var(--mx-button-height)); max-width: 100%; white-space: normal; overflow-wrap: anywhere; text-align: center; padding-block: .4rem; border-radius: var(--mx-button-radius); }
.mx-server-actions .mx-btn svg { flex: none; }
.mx-server-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem; }
.mx-server-name { display: grid; flex: 1 1 8rem; min-width: 0; }
.mx-server-name h3 { overflow-wrap: anywhere; }
.mx-server-head :deep(.mx-status) { flex: 0 1 auto; max-width: 100%; }
.mx-server-actions { display: flex; gap: .5rem; flex-wrap: wrap; margin-top: .2rem; }
.mx-server.is-unavailable, .mx-server.is-inactive { background: var(--mx-raised); }
</style>
