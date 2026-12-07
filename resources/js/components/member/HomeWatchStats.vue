<script setup>
import { CalendarDays, Clock3, Film, Play } from 'lucide-vue-next';
import { locale, t } from '../../support/i18n.js';

defineProps({ stats: { type: Object, required: true } });
function watchTime(minutes, hours) {
    const total = Math.max(0, Math.round(minutes ?? (hours ?? 0) * 60));
    const format = new Intl.NumberFormat(locale());
    const h = Math.floor(total / 60);
    const m = total % 60;
    return h ? [t(':hours h', { hours: format.format(h) }), m ? t(':minutes min', { minutes: format.format(m) }) : null].filter(Boolean).join(' ')
        : t(':minutes min', { minutes: format.format(m) });
}
</script>

<template>
    <dl class="home-metrics">
        <div class="home-metric">
            <Clock3 :size="20" aria-hidden="true" />
            <dt>{{ t('Last 30 days') }} · {{ t('Watch time') }}</dt>
            <dd>{{ watchTime(stats.minutes30, stats.hours30) }}</dd>
        </div>
        <div class="home-metric">
            <Play :size="20" aria-hidden="true" />
            <dt>{{ t('Plays') }}</dt>
            <dd>{{ stats.plays30.toLocaleString(locale()) }}</dd>
        </div>
        <div class="home-metric">
            <CalendarDays :size="20" aria-hidden="true" />
            <dt>{{ t('Last 7 days') }}</dt>
            <dd>{{ watchTime(stats.minutes7, stats.hours7) }}</dd>
        </div>
        <div v-if="stats.top" class="home-metric home-metric-top">
            <Film :size="20" aria-hidden="true" />
            <dt>{{ t('Most watched this year') }}</dt>
            <dd>{{ stats.top }}</dd>
        </div>
    </dl>
</template>

<style scoped>
.home-metrics { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; margin: 0; }
.home-metric { display: grid; gap: .4rem; align-content: start; padding: .8rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); background: var(--mx-raised); min-width: 0; }
.home-metric svg { color: var(--mx-accent-text); }
.home-metric dt { color: var(--mx-muted); font-size: .8125rem; }
.home-metric dd { margin: 0; color: var(--mx-text); font-size: 1.15rem; font-weight: 700; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.home-metric-top dd { font-size: 1rem; }
</style>
