<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { t } from '../../support/i18n.js';
import { periodQuery } from '../../support/insightsV2.js';

/** Range buttons (24 h to custom dates) and an optional server filter; each change reloads the page's address. */
const props = defineProps({ period: Object, ranges: Array, url: String, servers: Array, server: Number, extra: { type: Object, default: () => ({}) } });
const LABELS = { '24h': '24 hours', '7d': '7 days', '30d': '30 days', '90d': '90 days', custom: 'Custom' };
const day = iso => (iso ? iso.slice(0, 10) : '');
const from = ref(day(props.period.from));
const to = ref(day(props.period.to));
const custom = ref(props.period.range === 'custom');
const valid = computed(() => from.value && to.value && from.value <= to.value);

function go(extra = {}) {
    router.get(props.url, { ...props.extra, ...periodQuery(props.period), server: props.server || undefined, ...extra }, { preserveState: true, preserveScroll: true });
}
function pick(range) {
    if (range === 'custom') { custom.value = true; return; }
    custom.value = false;
    go({ range, from: undefined, to: undefined });
}
const apply = () => valid.value && go({ range: 'custom', from: from.value, to: to.value });
</script>

<template>
    <div class="ca-period">
        <div class="ca-range" role="group" :aria-label="t('Period')">
            <button v-for="r in ranges" :key="r" type="button" :aria-pressed="(custom ? 'custom' : period.range) === r" @click="pick(r)">{{ t(LABELS[r] ?? r) }}</button>
        </div>
        <form v-if="custom" class="cx-filters" @submit.prevent="apply">
            <label class="cx-field">{{ t('From') }}<input v-model="from" type="date" required></label>
            <label class="cx-field">{{ t('To') }}<input v-model="to" type="date" required :min="from"></label>
            <button class="cx-btn is-primary ca-tall" :disabled="!valid">{{ t('Apply') }}</button>
        </form>
        <label v-if="servers?.length > 1" class="cx-field ca-server">{{ t('Server') }}
            <select :value="server ?? ''" @change="go({ server: $event.target.value || undefined })">
                <option value="">{{ t('All servers') }}</option>
                <option v-for="s in servers" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
        </label>
    </div>
</template>
