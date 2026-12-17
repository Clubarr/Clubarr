<script setup>
import { themedIcon } from '../../../theme/roles.js';
import { Github, ChevronRight, Star, Users, Server, ClipboardList, ChartLine, MessagesSquare, Mail, Palette, Workflow, Settings, Plug, ArrowDownLeft, ChevronsLeft, ChevronsRight, Clapperboard, LogOut, Menu, Moon, Search, ShieldCheck, Sun, UserRound, X } from '../../../theme/icons.js';
import { adminDrawer } from '../../../theme/geometry.js';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue';
import { initials } from '../../support/format.js';
import { t } from '../../support/i18n.js';
import { useAccountTheme } from '../../support/accountTheme.js';
import CommandPalette from './CommandPalette.vue';
import AdminNavItem from './AdminNavItem.vue';
import { activeAdminPage, favoritePages, openAdminGroup, sidebarItems, sidebarBadge } from '../../support/adminNavigation.js';

const props = defineProps({ title: String, site: Object, viewer: Object, urls: Object, current: String });
const page = usePage();
const viewerRole = computed(() => (props.viewer?.role ?? 'Admin').replace(/\s*\(.*\)$/, ''));
const badges = inject('navigationBadges', ref({}));

// Every link appears only when the server gave its address, and it gives an
// address only for what the viewer's role may open.
const groupIcons = { People: Users, Media: Server, Requests: ClipboardList, Insights: ChartLine, Community: MessagesSquare, Mail, Website: Palette, Security: ShieldCheck, Automation: Workflow, System: Settings, 'From plugins': Plug };
const groups = computed(() => {
    const u = props.urls;
    const nav = page.props.adminNavigation?.links ?? {};
    const items = [
        { group: null, items: [{ key: 'overview', label: 'Overview', icon: themedIcon('admin', 'overview'), url: u.overview }] },
        { group: 'People', items: [
            { key: 'members', label: 'Members', icon: themedIcon('admin', 'members'), url: u.members },
            { key: 'invitations', label: 'Invitations', icon: themedIcon('admin', 'invitations'), url: u.invitations },
            { key: 'admin-applications', label: 'Admissions', icon: themedIcon('admin', 'admin-applications'), url: u.adminApplications },
            { key: 'admin-tickets', label: 'Support', icon: themedIcon('admin', 'admin-tickets'), url: badges.value.tickets === badges.value['admin-tickets'] ? (badges.value.ticketsLink ?? u.adminTickets) : u.adminTickets },
            { key: 'member-groups', label: 'Member groups', icon: themedIcon('admin', 'member-groups'), url: nav['member-groups'] },
            { key: 'admin-waitlist', label: 'Waiting list', icon: themedIcon('admin', 'admin-waitlist'), url: nav['admin-waitlist'] },
            { key: 'admin-extensions', label: 'Extension requests', icon: themedIcon('admin', 'admin-extensions'), url: nav['admin-extensions'] },
            { key: 'admin-wishes', label: 'Wishes', icon: themedIcon('admin', 'admin-wishes'), url: nav['admin-wishes'] },
            { key: 'wizard', label: 'Onboarding', icon: themedIcon('admin', 'wizard'), url: nav.wizard },
            { key: 'wizard-bundles', label: 'Onboarding bundles', icon: themedIcon('admin', 'wizard-bundles'), url: nav['wizard-bundles'] },
        ] },
        { group: 'Media', items: [
            { key: 'servers', label: 'Media servers', icon: themedIcon('admin', 'servers'), url: u.servers },
            { key: 'unmanaged-users', label: 'Unmanaged users', icon: themedIcon('admin', 'unmanaged-users'), url: u.unmanagedUsers },
            { key: 'integrations', label: 'Integrations', icon: themedIcon('admin', 'integrations'), url: u.integrations },
            { key: 'discord', label: 'Discord', icon: themedIcon('admin', 'discord'), url: nav.discord },
            { key: 'maintenance', label: 'Maintenance', icon: themedIcon('admin', 'maintenance'), url: nav.maintenance },
        ] },
        { group: 'Requests', items: [
            { key: 'request-settings', label: 'Request settings', icon: themedIcon('admin', 'request-settings'), url: u.requestSettings },
            { key: 'request-queue', label: 'Request queue', icon: themedIcon('admin', 'request-queue'), url: u.requestQueue, badge: 'request-settings' },
            { key: 'analytics-requests', label: 'Request analytics', icon: themedIcon('admin', 'analytics-requests'), url: nav['analytics-requests'] },
        ] },
        { group: 'Insights', items: [
            { key: 'admin-statistics', label: 'Statistics', icon: themedIcon('admin', 'admin-statistics'), url: u.adminStatistics },
            { key: 'analytics', label: 'Analytics', icon: themedIcon('admin', 'analytics'), url: u.analytics },
            { key: 'analytics-live', label: 'Live activity', icon: themedIcon('admin', 'analytics-live'), url: u.live },
            { key: 'analytics-servers', label: 'Server health', icon: themedIcon('admin', 'analytics-servers'), url: u.analyticsServers },
            { key: 'analytics-members', label: 'Member analytics', icon: themedIcon('admin', 'analytics-members'), url: nav['analytics-members'] },
            { key: 'analytics-automation', label: 'Automation analytics', icon: themedIcon('admin', 'analytics-automation'), url: nav['analytics-automation'] },
            { key: 'alert-center', label: 'Alert center', icon: themedIcon('admin', 'alert-center'), url: u.alertCenter },
            { key: 'reports', label: 'Reports', icon: themedIcon('admin', 'reports'), url: u.reports },
        ] },
        { group: 'Community', items: [
            { key: 'club-moderation', label: 'Club posts', icon: themedIcon('admin', 'club-moderation'), url: nav['club-moderation'] },
            { key: 'movie-nights', label: 'Movie nights', icon: themedIcon('admin', 'movie-nights'), url: nav['movie-nights'] },
            { key: 'challenges', label: 'Challenges', icon: themedIcon('admin', 'challenges'), url: nav.challenges },
            { key: 'announcements', label: 'Announcements', icon: themedIcon('admin', 'announcements'), url: nav.announcements },
        ] },
        { group: 'Mail', label: 'Communication', items: [
            { key: 'alerts', label: 'Notification settings', icon: themedIcon('admin', 'alerts'), url: nav.alerts },
            { key: 'mail', label: 'Mail settings', icon: themedIcon('admin', 'mail'), url: nav.mail },
            { key: 'mail-texts', label: 'Mail texts', icon: themedIcon('admin', 'mail-texts'), url: nav['mail-texts'] },
            { key: 'newsletters', label: 'Newsletters', icon: themedIcon('admin', 'newsletters'), url: nav.newsletters },
            { key: 'mail-log', label: 'Mail log', icon: themedIcon('admin', 'mail-log'), url: nav['mail-log'] },
        ] },
        { group: 'Website', label: 'Appearance & plugins', items: [
            { key: 'plugins', label: 'Plugins', icon: themedIcon('admin', 'plugins'), url: u.plugins },
            { key: 'marketplace', label: 'Plugin Marketplace', icon: themedIcon('admin', 'marketplace'), url: nav.marketplace },
            { key: 'languages', label: 'Languages', icon: themedIcon('admin', 'languages'), url: u.languages },
            { key: 'look', label: 'Appearance', icon: themedIcon('admin', 'look'), url: nav.look },
            { key: 'front-page', label: 'Front page', icon: themedIcon('admin', 'front-page'), url: nav['front-page'] },
            { key: 'site-pages', label: 'Pages', icon: themedIcon('admin', 'site-pages'), url: nav['site-pages'] },
            { key: 'pictures', label: 'Pictures', icon: themedIcon('admin', 'pictures'), url: nav.pictures },
        ] },
        { group: 'Security', items: [
            { key: 'security', label: 'Security', icon: themedIcon('admin', 'security'), url: u.security },
            { key: 'policies', label: 'Access policies', icon: themedIcon('admin', 'policies'), url: nav.policies },
            { key: 'roles', label: 'Roles', icon: themedIcon('admin', 'roles'), url: u.roles },
            { key: 'api-keys', label: 'API keys', icon: themedIcon('admin', 'api-keys'), url: u.apiKeys },
            { key: 'audit', label: 'Audit log', icon: themedIcon('admin', 'audit'), url: u.audit },
        ] },
        { group: 'Automation', items: [
            { key: 'workflows', label: 'Automation', icon: themedIcon('admin', 'workflows'), url: u.workflows },
            { key: 'access-automation', label: 'Access automation', icon: themedIcon('admin', 'access-automation'), url: nav['access-automation'] },
            { key: 'webhooks', label: 'Webhooks', icon: themedIcon('admin', 'webhooks'), url: u.webhooks },
        ] },
        { group: 'System', items: [
            { key: 'system', label: 'System health', icon: themedIcon('admin', 'system'), url: u.system },
            { key: 'jobs', label: 'Jobs & queues', icon: themedIcon('admin', 'jobs'), url: u.jobs },
            { key: 'checks', label: 'System checks', icon: themedIcon('admin', 'checks'), url: nav.checks },
            { key: 'backups', label: 'Backups', icon: themedIcon('admin', 'backups'), url: u.backups },
            { key: 'settings', label: 'Settings', icon: themedIcon('admin', 'settings'), url: u.settings },
            { key: 'management', label: 'More tools', icon: themedIcon('admin', 'management'), url: u.admin },
        ] },
    ];
    const extra = (page.props.pluginNavigation ?? []).filter(n => n.url);
    if (extra.length) items.push({ group: 'From plugins', items: extra.map(n => ({ key: `plugin:${n.key}`, label: n.label, icon: themedIcon('admin', 'plugin'), url: n.url, external: /^https:\/\//.test(n.url) })) });
    return items.map(g => ({
        ...g,
        id: g.group?.toLowerCase().replaceAll(' ', '-') ?? 'top',
        items: g.items.map(i => ({
            ...i,
            label: i.key.startsWith('plugin:') ? i.label : t(i.label),
            // The authoritative map applies the exact same permissions as the route.
            url: page.props.adminNavigation && !i.key.startsWith('plugin:')
                ? (nav[i.key] && i.key === 'admin-tickets' ? i.url || nav[i.key] : nav[i.key])
                : i.url,
        })).filter(i => i.url),
    })).filter(g => g.items.length);
});
const flat = computed(() => groups.value.flatMap(g => g.items.filter(i => !i.external).map(i => ({ ...i, group: g.label ?? g.group ?? 'Overview' }))));
const activeNav = computed(() => activeAdminPage(flat.value, props.current, page.url));
const preferences = ref({ favorites: [], closed: [] });
const navigationSaving = ref(false);
const navigationError = ref(false);
const manualGroup = ref(undefined);
const preferredGroup = computed(() => openAdminGroup(groups.value, activeNav.value, preferences.value.closed));
const pinned = computed(() => favoritePages(flat.value, preferences.value.favorites));
const pinnedKeys = computed(() => new Set(pinned.value.map(p => p.key)));
watch(() => page.props.adminNavigation, data => {
    preferences.value = { favorites: data?.favorites ?? [], closed: data?.closed ?? [] };
}, { immediate: true });
watch(activeNav, () => { manualGroup.value = undefined; });

async function saveNavigation(next) {
    const url = page.props.adminNavigation?.saveUrl;
    if (!url || navigationSaving.value) return false;
    navigationSaving.value = true;
    navigationError.value = false;
    try {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify(next),
        });
        if (!response.ok || response.redirected) throw new Error();
        const saved = await response.json();
        if (!Array.isArray(saved.favorites) || !Array.isArray(saved.closed)) throw new Error();
        preferences.value = saved;
        return true;
    } catch {
        navigationError.value = true;
        return false;
    } finally {
        navigationSaving.value = false;
    }
}

function groupActive(group) {
    return group.items.some(item => item.key === activeNav.value);
}
function groupOpen(group) {
    return !group.group || (collapsed.value && !drawer.value) || (manualGroup.value === undefined ? preferredGroup.value : manualGroup.value) === group.id;
}
function groupHasWaiting(group) {
    return group.items.some(item => Number(badges.value[item.badge ?? item.key]) > 0);
}
async function toggleGroup(group) {
    const opening = !groupOpen(group);
    const closed = [...new Set([...preferences.value.closed, ...groups.value.filter(g => g.group).map(g => g.id)])].filter(id => !opening || id !== group.id);
    // Plugin group is a known preference, but inaccessible groups remain harmless.
    if (await saveNavigation({ favorites: pinned.value.map(p => p.key), closed })) {
        manualGroup.value = opening ? group.id : null;
    }
}
async function toggleFavorite(item) {
    const favorites = pinned.value.map(p => p.key);
    if (favorites.includes(item.key)) favorites.splice(favorites.indexOf(item.key), 1);
    else if (favorites.length < 20) favorites.push(item.key);
    else return;
    await saveNavigation({ favorites, closed: preferences.value.closed });
}

const collapsed = ref(false);
const drawer = ref(false);
const drawerTrigger = ref(null);
const drawerClose = ref(null);
let mobile;
function resetDrawer() {
    if (!mobile.matches) drawer.value = false;
}
watch(drawer, open => {
    if (open) drawerClose.value?.focus();
    else if (mobile?.matches && !palette.value) drawerTrigger.value?.focus();
}, { flush: 'post' });
const menu = ref(false);
const accountMenuTrigger = ref(null);
const palette = ref(false);
const { theme, saving: themeSaving, failed: themeFailed, switchTheme } = useAccountTheme('admin', page);

function toggleCollapsed() {
    collapsed.value = !collapsed.value;
    try { localStorage.setItem('cx-sidebar', collapsed.value ? 'collapsed' : 'open'); } catch { /* private mode */ }
}
function onKey(event) {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        drawer.value = false;
        palette.value = !palette.value;
    } else if (event.key === 'Escape') {
        drawer.value = false;
        menu.value = false;
    }
}
function closeAccountMenu(event) {
    if (!menu.value) return;
    event.stopPropagation();
    menu.value = false;
    accountMenuTrigger.value?.focus();
}
function closeMenu(event) {
    if (!event.target.closest?.('.cx-menu')) menu.value = false;
}
let stopNavigate;
onMounted(() => {
    try { collapsed.value = localStorage.getItem('cx-sidebar') === 'collapsed'; } catch { /* private mode */ }
    mobile = window.matchMedia(adminDrawer);
    mobile.addEventListener('change', resetDrawer);
    window.addEventListener('keydown', onKey);
    document.addEventListener('click', closeMenu);
    stopNavigate = router.on('navigate', () => { drawer.value = false; menu.value = false; });
});
onUnmounted(() => {
    mobile?.removeEventListener('change', resetDrawer);
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('click', closeMenu);
    stopNavigate?.();
});
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform ?? '');
</script>

<template>
    <Head :title="`${title} · ${site.name}`" />
    <a class="skip" href="#content">Skip to content</a>
    <div class="cx" :data-theme-motion="page.props.themeMotionEnabled === false ? 'off' : undefined" :class="{ 'is-collapsed': collapsed, 'is-drawer-open': drawer }">
        <aside id="cx-sidebar" class="cx-sidebar" aria-label="Admin">
            <div class="cx-sidebar-head">
            <Link class="cx-brand" :href="urls.overview">
                <img v-if="site.logo" :src="site.logo" alt="">
                <span v-else class="cx-brand-mark"><Clapperboard data-icon-role="navigation" /></span>
                <span class="cx-brand-text"><span>{{ site.name }}</span><small>{{ t('Control center') }}</small></span>
            </Link>
            <button ref="drawerClose" type="button" class="cx-icon-btn cx-mobile-only cx-drawer-close" :aria-label="t('Close navigation')" @click="drawer = false">
                <X data-icon-role="playback" aria-hidden="true" />
            </button>
            </div>
            <nav class="cx-nav" :aria-label="t('Admin navigation')">
                <p v-if="navigationError" class="cx-nav-error" role="alert">Could not save navigation. Try again.</p>
                <div v-if="pinned.length" class="cx-nav-section" :aria-label="t('Favorites')">
                    <p class="cx-nav-group cx-favorites-heading"><Star data-icon-role="metadata" aria-hidden="true" /> {{ t('Favorites') }}</p>
                    <AdminNavItem v-for="item in pinned" :key="item.key" :item="item" :active="item.key === activeNav"
                        :current-page="item.key === activeNav" :pinned="true" :can-pin="true" :saving="navigationSaving"
                        :badge="badges[item.badge ?? item.key]" :collapsed="collapsed" @pin="toggleFavorite(item)" />
                </div>
                <div v-for="group in groups" :key="group.id" class="cx-nav-section" :class="{ 'is-expanded': group.group && groupOpen(group), 'is-current-group': group.group && groupActive(group) }">
                    <button v-if="group.group" type="button" class="cx-nav-group cx-nav-group-toggle" :class="{ 'is-active': groupActive(group) }"
                        :aria-expanded="groupOpen(group)" :aria-controls="'cx-nav-' + group.id"
                        :disabled="navigationSaving || !page.props.adminNavigation?.saveUrl" @click="toggleGroup(group)">
                        <span class="cx-nav-group-icon"><component :is="groupIcons[group.group] ?? Plug" data-icon-role="navigation" aria-hidden="true" /></span>
                        <span class="cx-nav-group-label">{{ t(group.label ?? group.group) }}</span>
                        <span v-if="!groupOpen(group) && groupHasWaiting(group)" class="cx-nav-count" aria-label="Contains waiting items">•</span>
                        <ChevronRight class="cx-nav-chevron" data-icon-role="inline" aria-hidden="true" />
                    </button>
                    <div v-show="groupOpen(group)" :id="'cx-nav-' + group.id" class="cx-nav-items">
                        <AdminNavItem v-for="item in sidebarItems(group)" :key="item.key" :item="item.activeKeys ? { ...item, label: t(item.label) } : item" :active="item.key === activeNav || item.activeKeys?.includes(activeNav)"
                            :current-page="item.key === activeNav && !pinnedKeys.has(item.key)" :pinned="pinnedKeys.has(item.key)"
                            :can-pin="!!page.props.adminNavigation?.saveUrl && !item.key.startsWith('plugin:')"
                            :saving="navigationSaving || (!pinnedKeys.has(item.key) && pinned.length >= 20)"
                            :badge="sidebarBadge(item, badges)" :collapsed="collapsed" @pin="toggleFavorite(item)" />
                    </div>
                </div>
            </nav>
            <div class="cx-sidebar-foot">
                <Link class="cx-nav-link" :href="urls.home" :title="collapsed ? t('Member view') : undefined">
                    <ArrowDownLeft data-icon-role="navigation" aria-hidden="true" /><span class="cx-nav-label">{{ t('Member view') }}</span>
                </Link>
                <button type="button" class="cx-nav-link cx-desktop-only"
                    :aria-expanded="!collapsed" aria-controls="cx-sidebar" @click="toggleCollapsed">
                    <component :is="collapsed ? ChevronsRight : ChevronsLeft" data-icon-role="navigation" aria-hidden="true" />
                    <span class="cx-nav-label">{{ collapsed ? t('Expand sidebar') : t('Collapse sidebar') }}</span>
                </button>
            </div>
        </aside>
        <div v-if="drawer" class="cx-scrim" aria-hidden="true" @click="drawer = false" />
        <div class="cx-main" :inert="drawer">
            <header class="cx-topbar">
                <button type="button" class="cx-icon-btn cx-mobile-only" ref="drawerTrigger" :aria-label="t('Open navigation')" aria-controls="cx-sidebar" :aria-expanded="drawer" @click="drawer = !drawer">
                    <component :is="drawer ? X : Menu" data-icon-role="playback" />
                </button>
                <button v-if="urls.adminSearch" type="button" class="cx-search-trigger" aria-haspopup="dialog" @click="palette = true">
                    <Search data-icon-role="action" aria-hidden="true" /><span>{{ t('Search members, pages…') }}</span><kbd class="cx-kbd">{{ isMac ? '⌘' : 'Ctrl' }} K</kbd>
                </button>
                <div class="cx-topbar-end">
                    <button type="button" class="cx-icon-btn" :aria-label="theme === 'dark' ? t('Use light mode') : t('Use dark mode')" :title="theme === 'dark' ? 'Light mode' : 'Dark mode'" :disabled="themeSaving" :aria-busy="themeSaving" @click="switchTheme">
                        <component :is="theme === 'dark' ? Sun : Moon" data-icon-role="navigation" />
                    </button>
                    <small v-if="themeFailed" role="alert">Could not save your theme preference. Try again.</small>
                    <div class="cx-menu" @keydown.esc="closeAccountMenu">
                        <button ref="accountMenuTrigger" type="button" class="cx-menu-trigger" :aria-label="t(':initials :name :role account menu', { initials: initials(viewer.name), name: viewer.name, role: viewerRole })" aria-controls="cx-account-menu" :aria-expanded="menu" @click="menu = !menu">
                            <span class="cx-avatar" aria-hidden="true">{{ initials(viewer.name) }}</span>
                            <span class="cx-menu-who"><span>{{ viewer.name }}</span><small>{{ viewerRole }}</small></span>
                        </button>
                        <div v-show="menu" id="cx-account-menu" class="cx-popover">
                            <Link :href="urls.account"><UserRound data-icon-role="action" aria-hidden="true" /> My account</Link>
                            <Link :href="urls.home"><ArrowDownLeft data-icon-role="action" aria-hidden="true" /> {{ t('Member view') }}</Link>
                            <Link v-if="urls.roles" :href="urls.roles"><ShieldCheck data-icon-role="action" aria-hidden="true" /> Roles &amp; permissions</Link>
                            <hr>
                            <form :action="urls.logout" method="post">
                                <input type="hidden" name="_token" :value="page.props.csrfToken">
                                <button><LogOut data-icon-role="action" aria-hidden="true" /> Sign out</button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>
            <main id="content" class="cx-content" tabindex="-1">
                <slot />
            </main>
            <footer class="cx-footer">
                <span>Clubarr {{ site.version }}</span>
                <a class="cx-footer-source" href="https://github.com/Clubarr/Clubarr" target="_blank" rel="noopener noreferrer">
                    <Github data-icon-role="action" aria-hidden="true" /><span>GitHub</span><span class="sr-only"> — {{ t('Source code') }}</span>
                </a>
            </footer>
        </div>
        <CommandPalette v-if="urls.adminSearch" :open="palette" :pages="flat" :search-url="urls.adminSearch" @close="palette = false" />
    </div>
</template>