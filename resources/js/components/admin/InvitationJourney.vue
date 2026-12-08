<script setup>
import { Mail, Eye, Ticket, CheckCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({ invite: { type: Object, required: true } });
const milestones = computed(() => [
    { label: 'Delivery', value: props.invite.delivery?.length ? props.invite.delivery.map(item => item.channel).join(' · ') : 'No delivery recorded', icon: Mail, observed: Boolean(props.invite.delivery?.length) },
    { label: 'Recorded visits', value: props.invite.recordedVisits ?? 0, icon: Eye, observed: (props.invite.recordedVisits ?? 0) > 0 },
    { label: 'Redemptions', value: props.invite.uses ?? 0, icon: Ticket, observed: (props.invite.uses ?? 0) > 0 },
    { label: 'Active accounts', value: props.invite.activeAccounts ?? 0, icon: CheckCircle, observed: (props.invite.activeAccounts ?? 0) > 0 },
]);
</script>

<template>
    <div v-if="!invite.template" class="cx-invite-journey" aria-label="Recorded invitation activity">
        <div class="cx-invite-milestones">
            <div v-for="item in milestones" :key="item.label" class="cx-invite-milestone" :class="{ 'is-observed': item.observed }">
                <span class="cx-hint"><component :is="item.icon" :size="14" aria-hidden="true" />{{ item.label }}</span>
                <strong>{{ item.value }}</strong>
            </div>
        </div>
        <p v-if="invite.waitingAccounts" class="cx-invite-waiting">{{ invite.waitingAccounts }} awaiting activation</p>
        <p class="cx-hint">{{ invite.recordedJoins ?? 0 }} recorded account {{ invite.recordedJoins === 1 ? 'join' : 'joins' }}</p>
    </div>
</template>

<style scoped>
.cx-invite-journey { min-width: 0; display: grid; gap: .45rem; }
.cx-invite-milestones { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .4rem; }
.cx-invite-milestone { border-top: 3px solid var(--cx-line); background: var(--cx-surface-2); border-radius: .4rem; padding: .5rem; min-width: 0; display: grid; gap: .25rem; overflow-wrap: anywhere; }
.cx-invite-milestone.is-observed { border-top-color: var(--cx-ok); }
.cx-invite-milestone .cx-hint { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem; }
.cx-invite-milestone strong { font-size: .83rem; }
.cx-invite-waiting { color: var(--cx-warn); font-size: .8rem; font-weight: 600; }
@media (max-width: 720px) { .cx-invite-milestones { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
