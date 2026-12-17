<script setup>
import { ArrowUpRight, Play, Server } from '../../../theme/icons.js';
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
            <span class="mx-server-mark"><Server data-icon-role="heading" aria-hidden="true" /></span>
            <div class="mx-server-name">
                <h3>{{ account.name }}</h3>
                <span class="mx-muted mx-small">{{ account.type }}<template v-if="account.watch && account.username"> · {{ hint }}</template></span>
            </div>
            <MxStatus :status="account.status" />
        </div>
        <p v-if="!account.watch" class="mx-muted mx-small">{{ hint }}</p>
        <div class="mx-server-actions">
            <a v-if="account.watch" class="mx-btn mx-btn-primary mx-btn-small" :href="account.watch" target="_blank" rel="noopener noreferrer">
                <Play data-icon-role="action" aria-hidden="true" />{{ t('Watch now') }}<span class="mx-sr"> · {{ account.name }}</span><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span>
            </a>
            <a v-else-if="account.status === 'pending' && account.kind === 'plex'" class="mx-btn mx-btn-primary mx-btn-small"
                href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer">
                {{ t('Open Plex invitations') }}<ArrowUpRight data-icon-role="action" aria-hidden="true" />
            </a>
            <a v-else-if="account.status === 'pending'" class="mx-btn mx-btn-primary mx-btn-small" :href="account.setup">{{ t('Finish setup') }}</a>
            <a v-else class="mx-btn mx-btn-small" :href="account.setup">{{ t('See details') }}</a>
            <a v-if="account.watch && account.setup" class="mx-btn mx-btn-small" :href="account.setup">{{ t('See details') }}<span class="mx-sr"> · {{ account.name }}</span></a>
        </div>
    </article>
</template>

<style scoped src="../../../theme/components/member/ServerTile.css"></style>
