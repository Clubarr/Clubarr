<script setup>
import VisualEffectsToggle from '../VisualEffectsToggle.vue';
import { themedIcon } from '../../../theme/roles.js';
import { Clapperboard, LogOut, Moon, Settings, Sun } from '../../../theme/icons.js';
import { tabCount } from '../../../theme/measurements.js';
import { brandMark } from '../../../theme/geometry.js';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { t } from '../../support/i18n.js';
import { useAccountTheme } from '../../support/accountTheme.js';
import { portalVisible } from '../../support/memberPortalV3.js';

const props = defineProps({ title: { type: String, required: true }, site: Object, viewer: Object, urls: Object, current: String, badges: Object });
const page = usePage();

// Where each page belongs in the navigation.
const SECTION = { home: 'home', requests: 'discover', find: 'library', access: 'access', devices: 'access', invite: 'access', club: 'club', wishes: 'club', help: 'help', stats: 'stats', account: 'account', 'my-security': 'account' };
const active = computed(() => SECTION[props.current] ?? props.current);

const primaryNav = computed(() => [
    { key: 'home', label: t('Home'), icon: themedIcon('member', 'home'), url: props.urls.home },
    { key: 'discover', label: t('Discover'), icon: themedIcon('member', 'discover'), url: props.urls.requests, badge: 'requests' },
    { key: 'access', label: t('My access'), tabLabel: t('Access'), icon: themedIcon('member', 'access'), url: props.urls.access, badge: 'access' },
    { key: 'club', label: t('Community'), tabLabel: t('Club'), icon: themedIcon('member', 'club'), url: props.urls.club, badge: 'club' },
    { key: 'help', label: t('Help'), icon: themedIcon('member', 'help'), url: props.badges?.helpLink ?? props.urls.help, badge: 'help' },
].filter(item => item.url));

const secondaryNav = computed(() => [
    { key: 'library', label: t('Library'), icon: themedIcon('member', 'library'), url: portalVisible(props.site?.portal, 'library') ? props.urls.find : null },
    { key: 'stats', label: t('Statistics'), icon: themedIcon('member', 'stats'), url: portalVisible(props.site?.portal, 'statistics') ? props.urls.stats : null },
].filter(item => item.url));
// The bottom tab bar holds at most five items; Store then moves to the account menu on small screens.
const tabs = computed(() => (primaryNav.value.length > 5 ? primaryNav.value.filter(item => item.key !== 'store') : primaryNav.value));
const nav = computed(() => [
    ...primaryNav.value.filter(item => ['home', 'discover'].includes(item.key)),
    ...secondaryNav.value,
    ...primaryNav.value.filter(item => !['home', 'discover'].includes(item.key)),
]);

const more = computed(() => [
    { label: t('My account'), icon: themedIcon('member', 'account'), url: props.urls.account },
    props.urls.devices ? { label: t('Devices'), icon: themedIcon('member', 'devices'), url: props.urls.devices } : null,
    props.urls.mySecurity ? { label: t('Devices and sign-ins'), icon: themedIcon('member', 'security'), url: props.urls.mySecurity } : null,
    props.urls.inviteFriend ? { label: t('Invite a friend'), icon: themedIcon('member', 'invite'), url: props.urls.inviteFriend } : null,
    props.viewer?.admin && props.urls.overview ? { label: t('Admin'), icon: themedIcon('member', 'admin'), url: props.urls.overview } : null,
].filter(item => item?.url));

const initials = computed(() => (props.viewer?.name ?? '').trim().split(/\s+/).slice(0, 2).map(part => part[0] ?? '').join('').toUpperCase());
const count = key => {
    const value = Number(props.badges?.[key] ?? 0);
    return value > 0 ? (value > 99 ? '99+' : String(value)) : null;
};

const { theme, saving: themeSaving, failed: themeFailed, switchTheme } = useAccountTheme('member', page);

const menuOpen = ref(false);
const menu = ref(null);
const menuButton = ref(null);
function closeMenu(focusButton = false) {
    menuOpen.value = false;
    if (focusButton) menuButton.value?.focus();
}
function outside(event) { if (menuOpen.value && !menu.value?.contains(event.target)) closeMenu(); }
function escape(event) { if (event.key === 'Escape' && menuOpen.value) closeMenu(true); }

// Screen readers pronounce the page in its language; it changes without a full reload.
watch(() => page.props?.locale, code => {
    if (code && typeof document !== 'undefined') document.documentElement.lang = code;
}, { immediate: true });

let stopNavigate;
onMounted(() => {
    document.addEventListener('click', outside);
    document.addEventListener('keydown', escape);
    stopNavigate = router.on('navigate', () => closeMenu());
});
onUnmounted(() => {
    document.removeEventListener('click', outside);
    document.removeEventListener('keydown', escape);
    stopNavigate?.();
});
</script>

<template>
    <Head :title="`${title} · ${site?.name ?? ''}`" />
    <div class="mx" :data-theme-engine="[2, 3].includes(page.props.themeEngine?.member) ? page.props.themeEngine?.member : undefined" :data-atmosphere="page.props.themeAtmosphere?.member ?? undefined" :data-theme-motion="page.props.themeMotionEnabled === false ? 'off' : undefined">
        <a class="mx-skip" href="#mx-content">{{ t('Skip to content') }}</a>
        <header class="mx-bar">
            <div class="mx-bar-inner">
                <Link class="mx-brand" :href="urls.home">
                    <img v-if="site?.logo" class="mx-brand-mark" :src="site.logo" alt="" v-bind="brandMark">
                    <span v-else class="mx-brand-mark" aria-hidden="true"><Clapperboard data-icon-role="navigation" /></span>
                    <span>{{ site?.name }}</span>
                </Link>
                <nav class="mx-nav" :aria-label="t('Main navigation')">
                    <Link v-for="item in nav" :key="item.key" :href="item.url" class="mx-nav-link" :aria-current="item.key === active ? 'page' : undefined">
                        <component :is="item.icon" data-icon-role="navigation" aria-hidden="true" />
                        <span>{{ item.label }}</span>
                        <span v-if="item.badge && count(item.badge)" class="mx-count"><span class="mx-sr">{{ t('New:') }} </span>{{ count(item.badge) }}</span>
                    </Link>
                </nav>
                <div class="mx-bar-tools">
                    <button type="button" class="mx-icon-btn mx-hide-small" :aria-pressed="theme === 'dark' ? 'true' : 'false'" :aria-label="t('Dark mode')" :disabled="themeSaving" :aria-busy="themeSaving" @click="switchTheme">
                        <Moon v-if="theme !== 'dark'" data-icon-role="navigation" aria-hidden="true" /><Sun v-else data-icon-role="navigation" aria-hidden="true" />
                    </button>
                    <small v-if="themeFailed" role="alert">{{ t('Could not save your theme preference. Try again.') }}</small>
                    <div ref="menu" class="mx-menu">
                        <button ref="menuButton" type="button" class="mx-menu-btn" :aria-expanded="menuOpen ? 'true' : 'false'" aria-controls="mx-account-menu" @click="menuOpen = !menuOpen">
                            <span class="mx-avatar" aria-hidden="true">{{ initials }}</span>
                            <span class="mx-sr">{{ t('Account menu for :name', { name: viewer?.name ?? '' }) }}</span>
                        </button>
                        <div v-show="menuOpen" id="mx-account-menu" class="mx-menu-panel">
                            <div class="mx-menu-head">
                                <strong>{{ viewer?.name }}</strong>
                            </div>
                            <Link v-for="item in more" :key="item.url" :href="item.url" class="mx-menu-item"><component :is="item.icon" data-icon-role="navigation" aria-hidden="true" />{{ item.label }}</Link>
                            <a v-if="urls.account" :href="urls.account + '#settings'" class="mx-menu-item" @click="closeMenu()"><Settings data-icon-role="navigation" aria-hidden="true" />{{ t('Settings') }}</a>
                            <hr class="mx-menu-sep">
                            <button type="button" class="mx-menu-item" :aria-pressed="theme === 'dark' ? 'true' : 'false'" :disabled="themeSaving" :aria-busy="themeSaving" @click="switchTheme">
                                <Moon v-if="theme !== 'dark'" data-icon-role="navigation" aria-hidden="true" /><Sun v-else data-icon-role="navigation" aria-hidden="true" />{{ t('Dark mode') }}
                            </button>
                            <hr class="mx-menu-sep">
                            <form :action="urls.logout" method="post">
                                <input type="hidden" name="_token" :value="page.props?.csrfToken">
                                <button class="mx-menu-item"><LogOut data-icon-role="navigation" aria-hidden="true" />{{ t('Sign out') }}</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <main id="mx-content" class="mx-main" tabindex="-1">
            <nav v-if="secondaryNav.length" class="mx-secondary-nav" :aria-label="t('Additional navigation')">
                <Link v-for="item in secondaryNav" :key="item.key" :href="item.url" class="mx-nav-link" :aria-current="item.key === active ? 'page' : undefined">
                    <component :is="item.icon" data-icon-role="navigation" aria-hidden="true" />
                    <span>{{ item.label }}</span>
                </Link>
            </nav>
            <slot />
        </main>
        <VisualEffectsToggle member />
        <footer class="mx-foot">Clubarr {{ site?.version }}</footer>
        <nav class="mx-tabbar" :aria-label="t('Main navigation')" :style="tabCount(tabs.length)">
            <Link v-for="item in tabs" :key="item.key" :href="item.url" class="mx-tab" :aria-current="item.key === active ? 'page' : undefined">
                <component :is="item.icon" data-icon-role="metric" aria-hidden="true" />
                <span>{{ item.tabLabel ?? item.label }}</span>
                <span v-if="item.badge && count(item.badge)" class="mx-count"><span class="mx-sr">{{ t('New:') }} </span>{{ count(item.badge) }}</span>
            </Link>
        </nav>
    </div>
</template>
