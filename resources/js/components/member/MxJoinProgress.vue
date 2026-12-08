<script setup>
import { Check, BookOpen, Server, UserRound } from 'lucide-vue-next';
import { computed } from 'vue';
import { t } from '../../support/i18n.js';

const props = defineProps({ current: { type: Number, required: true }, guideCount: { type: Number, default: 0 } });
const total = computed(() => props.guideCount + 2);
const active = computed(() => props.current === 0 ? 'access' : props.current === total.value - 1 ? 'account' : 'guide');
const stages = computed(() => [
    { key: 'access', label: t('Server access'), icon: Server, done: props.current > 0 },
    ...(props.guideCount ? [{ key: 'guide', label: active.value === 'guide' ? t('Guide :current of :total', { current: props.current, total: props.guideCount }) : t('Guides'), icon: BookOpen, done: active.value === 'account' }] : []),
    { key: 'account', label: t('Your account'), icon: UserRound, done: false },
]);
</script>

<template>
    <div class="mx-join-progress">
        <p class="mx-muted mx-small" aria-live="polite">{{ t('Step :current of :total', { current: current + 1, total }) }}</p>
        <ol class="join-stages" :aria-label="t('Progress')">
            <li v-for="stage in stages" :key="stage.key" :aria-current="stage.key === active ? 'step' : undefined" :class="{ 'is-done': stage.done }">
                <span class="join-stage-icon"><component :is="stage.done ? Check : stage.icon" :size="17" aria-hidden="true" /></span>
                <span>{{ stage.label }}<span v-if="stage.done" class="mx-sr"> · {{ t('Done') }}</span></span>
            </li>
        </ol>
    </div>
</template>

<style scoped>
.mx-join-progress { display: grid; gap: .55rem; min-width: 0; }
.join-stages { display: flex; gap: .35rem; padding: 0; margin: 0; list-style: none; }
.join-stages li { flex: 1; display: grid; justify-items: center; align-content: start; text-align: center; gap: .4rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); padding: .6rem .25rem; font-size: .75rem; min-width: 0; color: var(--mx-muted); overflow-wrap: anywhere; }
.join-stages li[aria-current] { border-color: var(--mx-accent); color: var(--mx-text); background: var(--mx-raised); }
.join-stages li.is-done { color: var(--mx-ok); }
.join-stage-icon { display: grid; place-items: center; width: 1.8rem; height: 1.8rem; border-radius: 50%; background: var(--mx-raised); }
</style>
