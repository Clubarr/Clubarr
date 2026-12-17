<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Sparkles } from '../../theme/icons.js';
import { effectsAllowed, getPortalEffects, setBrowserEffects, setPortalEffects, showEffectsToggle } from '../../theme/visual-effects.js';
import { t } from '../support/i18n.js';

const props = defineProps({ member: Boolean });
const page = usePage();
const localEnabled = ref(true);
const liveEffects = ref(page.props.visualEffects ?? []);
const saving = ref(false);
const failed = ref(false);
const preference = computed(() => page.props.themePreferences?.visualEffects);
const enabled = computed(() => typeof preference.value === 'boolean' ? preference.value : localEnabled.value);
const visible = computed(() => showEffectsToggle(liveEffects.value, page.props.celebration));
function syncGuest() { localEnabled.value = effectsAllowed(); liveEffects.value = getPortalEffects(); }
onMounted(() => {
    localEnabled.value = effectsAllowed();
    window.addEventListener('clubarr:visual-effects', syncGuest);
});
onUnmounted(() => window.removeEventListener('clubarr:visual-effects', syncGuest));

function toggle() {
    if (saving.value) return;
    const next = !enabled.value;
    const url = page.props.themePreferences?.saveUrl;
    failed.value = false;
    if (!url) {
        setBrowserEffects(next);
        localEnabled.value = next;
        return;
    }
    saving.value = true;
    let saved = false;
    router.post(url, { visual_effects: next }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: visit => {
            if (visit.props.themePreferences?.visualEffects === next) {
                saved = true;
                setPortalEffects(visit.props.visualEffects, next);
            }
        },
        onFinish: () => { saving.value = false; failed.value = !saved; },
    });
}
</script>

<template>
    <div v-if="visible" class="effects-corner" :data-member="member ? 'yes' : 'no'">
        <p v-if="failed" class="effects-corner-error" role="alert">{{ t('Could not save your effects preference. Try again.') }}</p>
        <button type="button" class="effects-corner-button" :aria-pressed="enabled" :aria-busy="saving" :disabled="saving" :aria-label="t('Visual effects')" :title="enabled ? t('Turn off visual effects') : t('Turn on visual effects')" @click="toggle">
            <Sparkles data-icon-role="inline" aria-hidden="true" />
            <span>{{ enabled ? t('Effects on') : t('Effects off') }}</span>
        </button>
    </div>
</template>

<style scoped src="../../theme/components/VisualEffectsToggle.css"></style>
