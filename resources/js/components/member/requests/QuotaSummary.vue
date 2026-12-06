<script setup>
import { computed } from 'vue';
import { t, tc } from '../../../support/i18n.js';

// The weekly allowance. remaining === null means no limit, shown as such and never as 0.
// resetsAt (optional) says when requests come back, as text the page already formatted.
const props = defineProps({ remaining: { type: Number, default: null }, limit: { type: Number, default: null }, resetsAt: String });
const unlimited = computed(() => props.remaining === null || props.limit === null);
const used = computed(() => (unlimited.value ? 0 : Math.max(0, Math.min(props.limit, props.limit - props.remaining))));
const percent = computed(() => (!unlimited.value && props.limit > 0 ? Math.round((used.value / props.limit) * 100) : 0));
const summary = computed(() => unlimited.value ? t('No weekly limit')
    : props.remaining === 0 ? t('No requests left this week')
        : tc('{1} 1 request left this week|[2,*] :count requests left this week', props.remaining));
</script>

<template>
    <section class="mx-quota" :aria-label="t('Your weekly requests')">
        <strong>{{ summary }}</strong>
        <template v-if="!unlimited">
            <div class="mx-meter">
                <div class="mx-meter-track" role="meter" :aria-valuenow="used" aria-valuemin="0" :aria-valuemax="limit"
                    :aria-valuetext="t(':used of :limit used', { used, limit })" :aria-label="t('Requests used this week')"><span :style="{ width: `${percent}%` }" /></div>
            </div>
            <small>{{ t(':used of :limit used', { used, limit }) }}</small>
        </template>
        <small v-if="resetsAt">{{ t('Resets :date', { date: resetsAt }) }}</small>
    </section>
</template>

<style scoped>
.mx-quota { display: grid; gap: .4rem; min-width: min(100%, 14rem); }
.mx-quota small { color: var(--mx-muted); font-size: .8125rem; }
</style>
