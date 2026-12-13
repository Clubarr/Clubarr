<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { Clapperboard, Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';
import { t } from '../support/i18n.js';
import { useAccountTheme } from '../support/accountTheme.js';

defineProps({ title: String, wide: Boolean, showcase: Boolean });
const page = usePage();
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
                    <img v-if="brand.logo" class="mx-brand-mark portal-brand-mark" :src="brand.logo" alt="" width="34" height="34">
                    <span v-else class="mx-brand-mark portal-brand-mark" aria-hidden="true"><Clapperboard :size="18" /></span>
                    <span class="portal-brand-name">{{ brand.name }}</span>
                </a>
                <div class="portal-actions">
                    <button type="button" class="mx-icon-btn portal-theme-toggle" :aria-pressed="theme === 'dark' ? 'true' : 'false'" :aria-label="t('Dark mode')" :disabled="themeSaving" :aria-busy="themeSaving" @click="switchTheme">
                        <Moon v-if="theme !== 'dark'" :size="18" aria-hidden="true" /><Sun v-else :size="18" aria-hidden="true" />
                    </button>
                </div>
                <small v-if="themeFailed" class="portal-theme-error" role="alert">{{ t('Could not save your theme preference. Try again.') }}</small>
            </div>
        </header>
        <div class="mx-public-inner">
            <main id="mx-content" class="mx-public-main" tabindex="-1">
                <aside v-if="showcase && !$slots.body" class="mx-public-showcase">
                    <div class="mx-public-symbol" aria-hidden="true"><img v-if="brand.logo" :src="brand.logo" alt=""><Clapperboard v-else :size="48" /></div>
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

<style>
.mx-public { position: relative; z-index: 1; display: grid; grid-template-rows: auto 1fr; min-height: 100svh; --mx-font: var(--member-font, var(--public-font, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif)); --mx-display: var(--cb-font-display, var(--mx-font)); }
.mx-public-inner { width: min(100% - 2rem, 32rem); min-width: 0; margin: 0 auto; padding: clamp(1rem, 3vh, 2rem) 0 0; display: grid; grid-template-rows: 1fr auto; gap: clamp(1rem, 3vh, 2rem); }
.mx-public.wide .mx-public-inner { width: min(100% - 2rem, 44rem); }
.mx-public.has-body .mx-public-inner { width: min(100% - 2rem, 68rem); }
.mx-public-top .mx-brand span:last-child { max-width: none; white-space: normal; }
.mx-public-top .portal-brand { flex: 1 1 10rem; }
.portal-theme-error { flex: 1 0 100%; color: var(--mx-fail); overflow-wrap: anywhere; }
.mx-public-main { display: grid; align-content: start; gap: 1.25rem; min-width: 0; }
.mx-public.has-showcase .mx-public-inner { width: min(100% - 2rem, 64rem); }
.mx-public.has-showcase .mx-public-main { align-content: center; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: stretch; gap: 1rem; }
.mx-public-showcase { min-width: 0; display: grid; align-content: center; justify-items: start; gap: 1rem; padding: clamp(1.5rem, 5vw, 3rem); background: var(--mx-raised); border: 1px solid var(--mx-line); border-radius: var(--mx-radius); }
.mx-public-symbol { display: grid; place-items: center; width: 5rem; height: 5rem; background: var(--mx-accent-soft); color: var(--mx-accent-text); border-radius: var(--mx-radius); }
.mx-public-symbol img { max-width: 90%; max-height: 90%; object-fit: contain; }
.mx-public-welcome { font: 750 clamp(1.8rem, 3.5vw, 3rem)/1.12 var(--mx-display); letter-spacing: -.035em; overflow-wrap: anywhere; }
.mx-public-foot { color: var(--mx-muted); font-size: .8125rem; text-align: center; }
@media (max-width: 760px) {
    .mx-public.has-showcase .mx-public-inner { width: min(100% - 2rem, 32rem); }
    .mx-public.has-showcase .mx-public-main { grid-template-columns: minmax(0, 1fr); }
    .mx-public-showcase { display: none; }
}
.mx-public-main:focus { outline: none; }
.mx-public-card { display: grid; gap: 1rem; align-content: start; padding: clamp(1.25rem, 4vw, 2rem); box-shadow: var(--mx-shadow); }
.mx-public-card h1 { font-size: clamp(1.6rem, 1.2rem + 1.6vw, 2.1rem); }
.mx-public-card { background: var(--mx-surface); }
.mx-public .mx-btn { max-width: 100%; white-space: normal; overflow-wrap: anywhere; text-align: center; }
.mx-public .mx-btn svg { flex: none; }
.mx-public .mx-input { min-width: 0; width: 100%; }
.mx-public .mx-form { max-width: none; }
.mx-public .mx-field > label { font-size: .875rem; font-weight: 600; }
.mx-public textarea[aria-invalid="true"] { border-color: var(--mx-fail); }
.mx-public .mx-honeypot { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
.mx-public fieldset { min-width: 0; margin: 0; padding: 0; border: 0; }
.mx-public legend { padding: 0; font-size: .875rem; font-weight: 600; }
.mx-public .mx-check { display: flex; align-items: flex-start; gap: .65rem; min-height: 2.75rem; padding: .5rem 0; font-size: .9375rem; cursor: pointer; }
.mx-public .mx-check input { flex: none; width: 1.25rem; height: 1.25rem; margin: .1rem 0 0; accent-color: var(--mx-accent); }
.mx-public .mx-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1rem; }
.mx-public .mx-link { display: inline-flex; align-items: center; min-height: 1.5rem; }
/* Setup and the guest conversation still use the older form pieces; they follow the member tokens here. */
.mx-public .public-form { display: grid; gap: 1rem; margin-top: .5rem; }
.mx-public .public-form label, .mx-public .public-form fieldset { display: grid; gap: .35rem; min-width: 0; font-size: .875rem; font-weight: 600; }
.mx-public .public-form fieldset { border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); padding: .8rem; }
.mx-public .public-form fieldset label { display: flex; align-items: baseline; gap: .55rem; font-weight: 400; }
.mx-public .public-form input:not([type="checkbox"], [type="radio"]), .mx-public .public-form textarea { width: 100%; min-height: 2.75rem; padding: .55rem .8rem; border: 1px solid var(--mx-control); border-radius: var(--mx-radius-sm); background: var(--mx-surface); color: var(--mx-text); font: inherit; font-weight: 400; }
.mx-public .public-form .button { min-height: 2.75rem; }
.mx-public .public-form .honeypot { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
</style>
