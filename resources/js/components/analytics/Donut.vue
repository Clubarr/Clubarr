<script setup>
import { computed } from 'vue';
import { number } from '../../support/format.js';
import { t } from '../../support/i18n.js';
import EChart from './EChart.vue';

/** A share chart with its own legend list (name, count, percent) so colour is never the only key. items: [{ name, value, tone }] */
const props = defineProps({ items: Array, label: String, height: { type: Number, default: 200 }, prefix: { type: String, default: 'cx' } });
const TOKENS = { accent: 'chart', info: 'info', ok: 'ok', warn: 'warn', fail: 'chart-fail', off: 'off' };
const total = computed(() => props.items.reduce((sum, i) => sum + i.value, 0));
const percent = v => (total.value ? Math.round((v / total.value) * 100) : 0);
const table = computed(() => ({ head: [t('Name'), t('Count'), t('Share')], rows: props.items.map(i => [i.name, number(i.value), `${percent(i.value)}%`]) }));
const option = p => ({
    tooltip: { trigger: 'item', formatter: ({ name, value, percent: pc }) => `${name.replace(/</g, '&lt;')}<br><strong>${number(value)}</strong> (${Math.round(pc)}%)` },
    series: [{ type: 'pie', radius: ['58%', '84%'], avoidLabelOverlap: true, label: { show: false }, itemStyle: { borderColor: p.surface, borderWidth: 2, borderRadius: 3 },
        data: props.items.filter(i => i.value > 0).map(i => ({ name: i.name, value: i.value, itemStyle: { color: p[i.tone ?? 'accent'] } })) }],
});
</script>

<template>
    <div class="ca-donut">
        <EChart :option="option" :label="label" :table="table" :height="height" :prefix="prefix" />
        <ul class="cx-list ca-donut-key" :aria-label="label">
            <li v-for="i in items" :key="i.name">
                <span class="cx-dot" :style="{ background: `var(--cx-${TOKENS[i.tone ?? 'accent']})` }" aria-hidden="true" />
                <span class="cx-list-main"><strong>{{ i.name }}</strong></span>
                <span class="cx-list-aside">{{ number(i.value) }} · {{ percent(i.value) }}%</span>
            </li>
        </ul>
    </div>
</template>
