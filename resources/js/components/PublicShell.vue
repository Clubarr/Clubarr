<script setup>
import { brandMark } from '../../theme/geometry.js';
import { Head, usePage } from '@inertiajs/vue3';
import { Clapperboard, Moon, Sun } from '../../theme/icons.js';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { effectsAllowed, setBrowserEffects } from '../../theme/visual-effects.js';
import { t } from '../support/i18n.js';
import { useAccountTheme } from '../support/accountTheme.js';

defineProps({ title: String, wide: Boolean, showcase: Boolean });
const page = usePage();
const guestEffects = ref(true);
function syncGuestEffects() { guestEffects.value = effectsAllowed(); }
onMounted(() => {
    syncGuestEffects();
    window.addEventListener('clubarr:visual-effects', syncGuestEffects);
});
onUnmounted(() => window.removeEventListener('clubarr:visual-effects', syncGuestEffects));
function toggleGuestEffects() {
    guestEffects.value = !effectsAllowed();
    setBrowserEffects(guestEffects.value);
}
const brand = computed(() => page.props.branding ?? { name: 'Clubarr', logo: null });

const { theme, saving: themeSaving, failed: themeFailed, switchTheme } = useAccountTheme('member', page);
</script>

<template>
    <Head :title="`${title} · ${brand.name}`" />
    <div class="mx mx-public" :data-theme-engine="[2, 3].includes(page.props.themeEngine?.public) ? page.props.themeEngine?.public : undefined" :data-atmosphere="page.props.themeAtmosphere?.public ?? undefined" :data-theme-motion="page.props.themeMotionEnabled === false ? 'off' : undefined" :class="{ wide, 'has-body': $slots.body, 'has-showcase': showcase && !$slots.body }">
        <a class="mx-skip" href="#mx-content">{{ t('Skip to content') }}</a>
        <header class="mx-public-top portal-header">
            <div class="portal-header-inner">
                <a class="mx-brand portal-brand" href="/">
                    <img v-if="brand.logo" class="mx-brand-mark portal-brand-mark" :src="brand.logo" alt="" v-bind="brandMark">
                    <span v-else class="mx-brand-mark portal-brand-mark" aria-hidden="true"><Clapperboard data-icon-role="navigation" /></span>
                    <span class="portal-brand-name">{{ brand.name }}</span>
                </a>
                <div class="portal-actions">
                    <button v-if="!page.props.themePreferences?.saveUrl && (page.props.visualEffects?.length || page.props.celebration)" type="button" class="mx-btn mx-btn-small" :aria-pressed="guestEffects" @click="toggleGuestEffects">{{ t('Visual effects') }}</button>
                    <button type="button" class="mx-icon-btn portal-theme-toggle" :aria-pressed="theme === 'dark' ? 'true' : 'false'" :aria-label="t('Dark mode')" :disabled="themeSaving" :aria-busy="themeSaving" @click="switchTheme">
                        <Moon v-if="theme !== 'dark'" data-icon-role="navigation" aria-hidden="true" /><Sun v-else data-icon-role="navigation" aria-hidden="true" />
                    </button>
                </div>
                <small v-if="themeFailed" class="portal-theme-error" role="alert">{{ t('Could not save your theme preference. Try again.') }}</small>
            </div>
        </header>
        <div class="mx-public-inner">
            <main id="mx-content" class="mx-public-main" tabindex="-1">
                <aside v-if="showcase && !$slots.body" class="mx-public-showcase">
                    <div class="mx-public-symbol" aria-hidden="true"><img v-if="brand.logo" :src="brand.logo" alt=""><Clapperboard v-else data-icon-role="brand" /></div>
                    <p class="mx-public-welcome">{{ t('Welcome to :site', { site: brand.name }) }}</p>
                    <span class="mx-muted">{{ t('Your account') }}</span>
                </aside>
                <slot name="body">
                    <section class="mx-card mx-public-card">
                        <h1>{{ title }}</h1>
                        <slot />
                    </section>
                </slot>
            </main>
            <footer class="mx-public-foot portal-footer">{{ brand.name }}</footer>
        </div>
    </div>
</template>

<style src="../../theme/components/PublicShell.css"></style>
