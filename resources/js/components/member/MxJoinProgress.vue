<script setup>
import { themedIcon } from '../../../theme/roles.js';
import { Check } from '../../../theme/icons.js';
import { computed } from 'vue';
import { t } from '../../support/i18n.js';

const props = defineProps({ current: { type: Number, required: true }, guideCount: { type: Number, default: 0 } });
const total = computed(() => props.guideCount + 2);
const active = computed(() => props.current === 0 ? 'access' : props.current === total.value - 1 ? 'account' : 'guide');
const stages = computed(() => [
    { key: 'access', label: t('Server access'), icon: themedIcon('onboarding', 'access'), done: props.current > 0 },
    ...(props.guideCount ? [{ key: 'guide', label: active.value === 'guide' ? t('Guide :current of :total', { current: props.current, total: props.guideCount }) : t('Guides'), icon: themedIcon('onboarding', 'guide'), done: active.value === 'account' }] : []),
    { key: 'account', label: t('Your account'), icon: themedIcon('onboarding', 'account'), done: false },
]);
</script>

<template>
    <div class="mx-join-progress">
        <p class="mx-muted mx-small" aria-live="polite">{{ t('Step :current of :total', { current: current + 1, total }) }}</p>
        <ol class="join-stages" :aria-label="t('Progress')">
            <li v-for="stage in stages" :key="stage.key" :aria-current="stage.key === active ? 'step' : undefined" :class="{ 'is-done': stage.done }">
                <span class="join-stage-icon"><component :is="stage.done ? Check : stage.icon" data-icon-role="feedback" aria-hidden="true" /></span>
                <span>{{ stage.label }}<span v-if="stage.done" class="mx-sr"> · {{ t('Done') }}</span></span>
            </li>
        </ol>
    </div>
</template>

<style scoped src="../../../theme/components/member/MxJoinProgress.css"></style>
