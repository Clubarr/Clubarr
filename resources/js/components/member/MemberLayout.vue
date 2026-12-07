<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BarChart3, Clapperboard, CircleHelp, Compass, Gift, House, Languages, LogOut, MonitorSmartphone, Moon, PanelsTopLeft, Search, ShieldCheck, Star, Sun, Ticket, UserRound, Users } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { locale, t } from '../../support/i18n.js';
import { readMemberTheme, toggleMemberTheme } from '../../support/memberTheme.js';

const props = defineProps({ title: { type: String, required: true }, site: Object, viewer: Object, urls: Object, current: String, badges: Object });
const page = usePage();

// Where each page belongs in the navigation.
const SECTION = { home: 'home', requests: 'discover', find: 'discover', access: 'access', devices: 'access', invite: 'access', club: 'club', wishes: 'club', help: 'help', stats: 'account', account: 'account', 'my-security': 'account' };
const active = computed(() => SECTION[props.current] ?? props.current);

const nav = computed(() => [
    { key: 'home', label: t('Home'), icon: House, url: props.urls.home },
    { key: 'discover', label: t('Discover'), icon: Compass, url: props.urls.requests ?? props.urls.find, badge: 'requests' },
    { key: 'access', label: t('My access'), icon: Ticket, url: props.urls.access, badge: 'access' },
    { key: 'club', label: t('Club'), icon: Users, url: props.urls.club, badge: 'club' },
    { key: 'help', label: t('Help'), icon: CircleHelp, url: props.badges?.helpLink ?? props.urls.help, badge: 'help' },
].filter(item => item.url));

const more = computed(() => [
    { label: t('My account'), icon: UserRound, url: props.urls.account },
    { label: t('Statistics'), icon: BarChart3, url: props.urls.stats },
    props.urls.find && props.urls.requests ? { label: t('Find on my servers'), icon: Search, url: props.urls.find } : null,
    props.urls.wishes ? { label: t('Wishes'), icon: Star, url: props.urls.wishes } : null,
    props.urls.devices ? { label: t('Devices'), icon: MonitorSmartphone, url: props.urls.devices } : null,
    props.urls.mySecurity ? { label: t('Devices and sign-ins'), icon: ShieldCheck, url: props.urls.mySecurity } : null,
    props.urls.inviteFriend ? { label: t('Invite a friend'), icon: Gift, url: props.urls.inviteFriend } : null,
    props.viewer?.admin && props.urls.overview ? { label: t('Admin'), icon: PanelsTopLeft, url: props.urls.overview } : null,
].filter(Boolean));

const initials = computed(() => (props.viewer?.name ?? '').trim().split(/\s+/).slice(0, 2).map(part => part[0] ?? '').join('').toUpperCase());
const count = key => {
    const value = Number(props.badges?.[key] ?? 0);
    return value > 0 ? (value > 99 ? '99+' : String(value)) : null;
};

const theme = ref('light');
function switchTheme() { theme.value = toggleMemberTheme(); }

const menuOpen = ref(false);
const menu = ref(null);
const menuButton = ref(null);
function closeMenu(focusButton = false) {
    menuOpen.value = false;
    if (focusButton) menuButton.value?.focus();
}
function outside(event) { if (menuOpen.value && !menu.value?.contains(event.target)) closeMenu(); }
function escape(event) { if (event.key === 'Escape' && menuOpen.value) closeMenu(true); }

const locales = computed(() => Object.entries(page.props?.locales ?? {}));
function chooseLocale(code) {
    if (!props.urls.locale || code === locale()) return;
    router.post(props.urls.locale, { locale: code }, { preserveScroll: true, onFinish: () => closeMenu() });
}

// Screen readers pronounce the page in its language; it changes without a full reload.
watch(() => page.props?.locale, code => {
    if (code && typeof document !== 'undefined') document.documentElement.lang = code;
}, { immediate: true });

let stopNavigate;
onMounted(() => {
    theme.value = readMemberTheme();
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
    <div class="mx">
        <a class="mx-skip" href="#mx-content">{{ t('Skip to content') }}</a>
        <header class="mx-bar">
            <div class="mx-bar-inner">
                <Link class="mx-brand" :href="urls.home">
                    <img v-if="site?.logo" class="mx-brand-mark" :src="site.logo" alt="" width="34" height="34">
                    <span v-else class="mx-brand-mark" aria-hidden="true"><Clapperboard :size="18" /></span>
                    <span>{{ site?.name }}</span>
                </Link>
                <nav class="mx-nav" :aria-label="t('Main navigation')">
                    <Link v-for="item in nav" :key="item.key" :href="item.url" class="mx-nav-link" :aria-current="item.key === active ? 'page' : undefined">
                        <component :is="item.icon" :size="18" aria-hidden="true" />
                        <span>{{ item.label }}</span>
                        <span v-if="item.badge && count(item.badge)" class="mx-count"><span class="mx-sr">{{ t('New:') }} </span>{{ count(item.badge) }}</span>
                    </Link>
                </nav>
                <div class="mx-bar-tools">
                    <button type="button" class="mx-icon-btn mx-hide-small" :aria-pressed="theme === 'dark' ? 'true' : 'false'" :aria-label="t('Dark mode')" @click="switchTheme">
                        <Moon v-if="theme !== 'dark'" :size="18" aria-hidden="true" /><Sun v-else :size="18" aria-hidden="true" />
                    </button>
                    <div ref="menu" class="mx-menu">
                        <button ref="menuButton" type="button" class="mx-menu-btn" :aria-expanded="menuOpen ? 'true' : 'false'" aria-controls="mx-account-menu" @click="menuOpen = !menuOpen">
                            <span class="mx-avatar" aria-hidden="true">{{ initials }}</span>
                            <span class="mx-sr">{{ t('Account menu for :name', { name: viewer?.name ?? '' }) }}</span>
                        </button>
                        <div v-show="menuOpen" id="mx-account-menu" class="mx-menu-panel">
                            <div class="mx-menu-head">
                                <strong>{{ viewer?.name }}</strong>
                            </div>
                            <Link v-for="item in more" :key="item.url" :href="item.url" class="mx-menu-item"><component :is="item.icon" :size="18" aria-hidden="true" />{{ item.label }}</Link>
                            <hr class="mx-menu-sep">
                            <button type="button" class="mx-menu-item" :aria-pressed="theme === 'dark' ? 'true' : 'false'" @click="switchTheme">
                                <Moon v-if="theme !== 'dark'" :size="18" aria-hidden="true" /><Sun v-else :size="18" aria-hidden="true" />{{ t('Dark mode') }}
                            </button>
                            <template v-if="urls.locale && locales.length > 1">
                                <div role="group" :aria-label="t('Language')">
                                    <button v-for="[code, name] in locales" :key="code" type="button" class="mx-menu-item" :lang="code" :aria-pressed="code === locale() ? 'true' : 'false'" @click="chooseLocale(code)">
                                        <Languages :size="18" aria-hidden="true" />{{ name }}
                                    </button>
                                </div>
                            </template>
                            <hr class="mx-menu-sep">
                            <form :action="urls.logout" method="post">
                                <input type="hidden" name="_token" :value="page.props?.csrfToken">
                                <button class="mx-menu-item"><LogOut :size="18" aria-hidden="true" />{{ t('Sign out') }}</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <main id="mx-content" class="mx-main" tabindex="-1">
            <slot />
        </main>
        <footer class="mx-foot">Clubarr {{ site?.version }}</footer>
        <nav class="mx-tabbar" :aria-label="t('Main navigation')" :style="{ '--mx-tabs': nav.length }">
            <Link v-for="item in nav" :key="item.key" :href="item.url" class="mx-tab" :aria-current="item.key === active ? 'page' : undefined">
                <component :is="item.icon" :size="21" aria-hidden="true" />
                <span>{{ item.label }}</span>
                <span v-if="item.badge && count(item.badge)" class="mx-count"><span class="mx-sr">{{ t('New:') }} </span>{{ count(item.badge) }}</span>
            </Link>
        </nav>
    </div>
</template>
