<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { Clapperboard, Moon, Sun } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { t } from '../support/i18n.js';
import { readMemberTheme, toggleMemberTheme } from '../support/memberTheme.js';

defineProps({ title: String, wide: Boolean });
const page = usePage();
const brand = computed(() => page.props.branding);

// The page sets data-mx-theme before it paints; this only follows the member's switch.
const theme = ref('light');
onMounted(() => { theme.value = readMemberTheme(); });
function switchTheme() { theme.value = toggleMemberTheme(); }
</script>

<template>
    <Head :title="`${title} · ${brand.name}`" />
    <div class="mx mx-public" :class="{ wide, 'has-body': $slots.body }">
        <a class="mx-skip" href="#mx-content">{{ t('Skip to content') }}</a>
        <div class="mx-public-inner">
            <header class="mx-public-top">
                <a class="mx-brand" href="/">
                    <img v-if="brand.logo" class="mx-brand-mark" :src="brand.logo" alt="" width="34" height="34">
                    <span v-else class="mx-brand-mark" aria-hidden="true"><Clapperboard :size="18" /></span>
                    <span>{{ brand.name }}</span>
                </a>
                <button type="button" class="mx-icon-btn" :aria-pressed="theme === 'dark' ? 'true' : 'false'" :aria-label="t('Dark mode')" @click="switchTheme">
                    <Moon v-if="theme !== 'dark'" :size="18" aria-hidden="true" /><Sun v-else :size="18" aria-hidden="true" />
                </button>
            </header>
            <main id="mx-content" class="mx-public-main" tabindex="-1">
                <slot name="body">
                    <section class="mx-card mx-public-card">
                        <h1>{{ title }}</h1>
                        <slot />
                    </section>
                </slot>
            </main>
        </div>
    </div>
</template>

<style>
.mx-public { position: relative; --mx-font: var(--public-font, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif); --mx-display: var(--cb-font-display, var(--mx-font)); }
.mx-public-inner { width: min(100% - 2rem, 30rem); margin: 0 auto; padding: clamp(1.25rem, 5vh, 3rem) 0 3rem; display: grid; gap: 1.5rem; }
.mx-public.wide .mx-public-inner { width: min(100% - 2rem, 44rem); }
.mx-public.has-body .mx-public-inner { width: min(100% - 2rem, 68rem); }
.mx-public-top { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.mx-public-top .mx-brand span:last-child { max-width: 18rem; }
.mx-public-main { display: grid; gap: 1.25rem; min-width: 0; }
.mx-public-main:focus { outline: none; }
.mx-public-card { display: grid; gap: 1rem; align-content: start; padding: clamp(1.25rem, 4vw, 2rem); box-shadow: var(--mx-shadow); }
.mx-public-card h1 { font-size: clamp(1.6rem, 1.2rem + 1.6vw, 2.1rem); }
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
