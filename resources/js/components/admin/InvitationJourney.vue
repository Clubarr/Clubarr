<script setup>
import { themedIcon } from '../../../theme/roles.js';
import { computed } from 'vue';

const props = defineProps({ invite: { type: Object, required: true } });
const milestones = computed(() => [
    { label: 'Delivery', value: props.invite.delivery?.length ? props.invite.delivery.map(item => item.channel).join(' · ') : 'No delivery recorded', icon: themedIcon('journey', 'delivery'), observed: Boolean(props.invite.delivery?.length) },
    { label: 'Recorded visits', value: props.invite.recordedVisits ?? 0, icon: themedIcon('journey', 'visits'), observed: (props.invite.recordedVisits ?? 0) > 0 },
    { label: 'Redemptions', value: props.invite.uses ?? 0, icon: themedIcon('journey', 'redemptions'), observed: (props.invite.uses ?? 0) > 0 },
    { label: 'Active accounts', value: props.invite.activeAccounts ?? 0, icon: themedIcon('journey', 'accounts'), observed: (props.invite.activeAccounts ?? 0) > 0 },
]);
</script>

<template>
    <div v-if="!invite.template" class="cx-invite-journey" aria-label="Recorded invitation activity">
        <div class="cx-invite-milestones">
            <div v-for="item in milestones" :key="item.label" class="cx-invite-milestone" :class="{ 'is-observed': item.observed }">
                <span class="cx-hint"><component :is="item.icon" data-icon-role="hint" aria-hidden="true" />{{ item.label }}</span>
                <strong>{{ item.value }}</strong>
            </div>
        </div>
        <p v-if="invite.waitingAccounts" class="cx-invite-waiting">{{ invite.waitingAccounts }} awaiting activation</p>
        <p class="cx-hint">{{ invite.recordedJoins ?? 0 }} recorded account {{ invite.recordedJoins === 1 ? 'join' : 'joins' }}</p>
    </div>
</template>

<style scoped src="../../../theme/components/admin/InvitationJourney.css"></style>
