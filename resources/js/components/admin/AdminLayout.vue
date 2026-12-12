<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Github, Bell, ChevronDown, ChevronRight, FileText, Globe, Image, Mail, Megaphone, Newspaper, Palette, Star, Trophy, Wrench, Activity, ArrowDownLeft, ChartColumn, ChartLine, ChevronsLeft, ChevronsRight, Clapperboard, DatabaseBackup, FileChartColumn, Gauge, HeartPulse, Inbox, KeyRound, Languages, ListChecks, ListTodo, LogOut, Menu, MessagesSquare, Moon, PanelsTopLeft, Plug, Radio, Repeat, Search, Server, Settings, ShieldAlert, ShieldCheck, Siren, Package, Sparkles, Store, Sun, Ticket, UserRound, Users, Webhook, Workflow, X } from 'lucide-vue-next';
import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue';
import { initials } from '../../support/format.js';
import { t } from '../../support/i18n.js';
import { useAccountTheme } from '../../support/accountTheme.js';
import CommandPalette from './CommandPalette.vue';
import AdminNavItem from './AdminNavItem.vue';
import { activeAdminPage, favoritePages, openAdminGroup } from '../../support/adminNavigation.js';

const props = defineProps({ title: String, site: Object, viewer: Object, urls: Object, current: String });
const page = usePage();
const viewerRole = computed(() => (props.viewer?.role ?? 'Admin').replace(/\s*\(.*\)$/, ''));
const badges = inject('navigationBadges', ref({}));

// Every link appears only when the server gave its address, and it gives an
// address only for what the viewer's role may open.
const groups = computed(() => {
    const u = props.urls;
    const nav = page.props.adminNavigation?.links ?? {};
    const items = [
        { group: null, items: [{ key: 'overview', label: 'Overview', icon: Gauge, url: u.overview }] },
        { group: 'People', items: [
            { key: 'members', label: 'Members', icon: Users, url: u.members },
            { key: 'invitations', label: 'Invitations', icon: Ticket, url: u.invitations },
            { key: 'admin-applications', label: 'Admissions', icon: UserRound, url: u.adminApplications },
            { key: 'admin-tickets', label: 'Support', icon: MessagesSquare, url: badges.value.tickets === badges.value['admin-tickets'] ? (badges.value.ticketsLink ?? u.adminTickets) : u.adminTickets },
            { key: 'member-groups', label: 'Member groups', icon: Users, url: nav['member-groups'] },
            { key: 'admin-waitlist', label: 'Waiting list', icon: ListTodo, url: nav['admin-waitlist'] },
            { key: 'admin-extensions', label: 'Extension requests', icon: ListChecks, url: nav['admin-extensions'] },
            { key: 'admin-wishes', label: 'Wishes', icon: Sparkles, url: nav['admin-wishes'] },
            { key: 'wizard', label: 'Onboarding', icon: ListChecks, url: nav.wizard },
            { key: 'wizard-bundles', label: 'Onboarding bundles', icon: Inbox, url: nav['wizard-bundles'] },
        ] },
        { group: 'Commerce', label: 'Catalogue', items: [
            { key: 'commerce-storefront', label: 'Storefront', icon: Store, url: nav['commerce-storefront'] },
            { key: 'commerce-products', label: 'Products', icon: Package, url: nav['commerce-products'] },
            { key: 'commerce-promotions', label: 'Promotions', icon: Ticket, url: nav['commerce-promotions'] },
            { key: 'commerce-capacity', label: 'Capacity', icon: Package, url: nav['commerce-capacity'] },
        ] },
        { group: 'Commerce billing', label: 'Commerce billing', items: [
            { key: 'commerce-orders', label: 'Orders', icon: Inbox, url: nav['commerce-orders'] },
            { key: 'commerce-subscriptions', label: 'Subscriptions', icon: Repeat, url: nav['commerce-subscriptions'] },
            { key: 'commerce-documents-list', label: 'Documents', icon: FileText, url: nav['commerce-documents-list'] },
            { key: 'commerce-reports', label: 'Reports', icon: ChartColumn, url: nav['commerce-reports'] },
            { key: 'commerce-reconciliation', label: 'Review queue', icon: ListChecks, url: nav['commerce-reconciliation'] },
        ] },
        { group: 'Commerce setup', label: 'Commerce setup', items: [
            { key: 'commerce-settings', label: 'General settings', icon: Settings, url: nav['commerce-settings'] },
            { key: 'commerce-gateways', label: 'Payment gateways', icon: Plug, url: nav['commerce-gateways'] },
            { key: 'commerce-tax', label: 'Tax settings', icon: FileText, url: nav['commerce-tax'] },
            { key: 'commerce-legal', label: 'Legal pages', icon: FileText, url: nav['commerce-legal'] },
            { key: 'commerce-documents', label: 'Seller & documents', icon: FileText, url: nav['commerce-documents'] },
            { key: 'commerce-test-center', label: 'Test Center', icon: ListChecks, url: nav['commerce-test-center'] },
            { key: 'commerce-webhooks', label: 'Webhook inbox', icon: Webhook, url: nav['commerce-webhooks'] },
        ] },
        { group: 'Media', items: [
            { key: 'servers', label: 'Media servers', icon: Server, url: u.servers },
            { key: 'unmanaged-users', label: 'Unmanaged users', icon: Users, url: u.unmanagedUsers },
            { key: 'integrations', label: 'Integrations', icon: Plug, url: u.integrations },
            { key: 'discord', label: 'Discord', icon: MessagesSquare, url: nav.discord },
            { key: 'maintenance', label: 'Maintenance', icon: Wrench, url: nav.maintenance },
            { key: 'request-settings', label: 'Request settings', icon: Sparkles, url: u.requestSettings },
            { key: 'request-queue', label: 'Request queue', icon: Inbox, url: u.requestQueue, badge: 'request-settings' },
            { key: 'admin-statistics', label: 'Statistics', icon: ChartColumn, url: u.adminStatistics },
        ] },
        { group: 'Insights', items: [
            { key: 'analytics', label: 'Analytics', icon: ChartLine, url: u.analytics },
            { key: 'analytics-live', label: 'Live activity', icon: Radio, url: u.live },
            { key: 'analytics-servers', label: 'Server health', icon: HeartPulse, url: u.analyticsServers },
            { key: 'analytics-members', label: 'Member analytics', icon: Users, url: nav['analytics-members'] },
            { key: 'analytics-requests', label: 'Request analytics', icon: ChartLine, url: nav['analytics-requests'] },
            { key: 'analytics-automation', label: 'Automation analytics', icon: Workflow, url: nav['analytics-automation'] },
            { key: 'alert-center', label: 'Alert center', icon: Siren, url: u.alertCenter },
            { key: 'reports', label: 'Reports', icon: FileChartColumn, url: u.reports },
        ] },
        { group: 'Community', items: [
            { key: 'club-moderation', label: 'Club posts', icon: MessagesSquare, url: nav['club-moderation'] },
            { key: 'movie-nights', label: 'Movie nights', icon: Clapperboard, url: nav['movie-nights'] },
            { key: 'challenges', label: 'Challenges', icon: Trophy, url: nav.challenges },
            { key: 'announcements', label: 'Announcements', icon: Megaphone, url: nav.announcements },
        ] },
        { group: 'Mail', items: [
            { key: 'mail', label: 'Mail settings', icon: Mail, url: nav.mail },
            { key: 'mail-texts', label: 'Mail texts', icon: FileText, url: nav['mail-texts'] },
            { key: 'newsletters', label: 'Newsletters', icon: Newspaper, url: nav.newsletters },
            { key: 'mail-log', label: 'Mail log', icon: ListChecks, url: nav['mail-log'] },
        ] },
        { group: 'Website', items: [
            { key: 'look', label: 'Appearance', icon: Palette, url: nav.look },
            { key: 'front-page', label: 'Front page', icon: Globe, url: nav['front-page'] },
            { key: 'site-pages', label: 'Pages', icon: FileText, url: nav['site-pages'] },
            { key: 'pictures', label: 'Pictures', icon: Image, url: nav.pictures },
        ] },
        { group: 'Security', items: [
            { key: 'security', label: 'Security', icon: ShieldAlert, url: u.security },
            { key: 'policies', label: 'Access policies', icon: ShieldCheck, url: nav.policies },
            { key: 'roles', label: 'Roles', icon: KeyRound, url: u.roles },
            { key: 'api-keys', label: 'API keys', icon: KeyRound, url: u.apiKeys },
            { key: 'audit', label: 'Audit log', icon: ListChecks, url: u.audit },
        ] },
        { group: 'Automation', items: [
            { key: 'workflows', label: 'Automation', icon: Workflow, url: u.workflows },
            { key: 'access-automation', label: 'Access automation', icon: ListChecks, url: nav['access-automation'] },
            { key: 'plugins', label: 'Plugins', icon: Plug, url: u.plugins },
            { key: 'marketplace', label: 'Plugin Marketplace', icon: Sparkles, url: nav.marketplace },
            { key: 'webhooks', label: 'Webhooks', icon: Webhook, url: u.webhooks },
        ] },
        { group: 'System', items: [
            { key: 'system', label: 'System health', icon: Activity, url: u.system },
            { key: 'languages', label: 'Languages', icon: Languages, url: u.languages },
            { key: 'jobs', label: 'Jobs & queues', icon: ListTodo, url: u.jobs },
            { key: 'alerts', label: 'Notification settings', icon: Bell, url: nav.alerts },
            { key: 'checks', label: 'System checks', icon: ListChecks, url: nav.checks },
            { key: 'backups', label: 'Backups', icon: DatabaseBackup, url: u.backups },
            { key: 'settings', label: 'Settings', icon: Settings, url: u.settings },
            { key: 'management', label: 'More tools', icon: PanelsTopLeft, url: u.admin },
        ] },
    ];
    const extra = (page.props.pluginNavigation ?? []).filter(n => n.url);
    if (extra.length) items.push({ group: 'From plugins', items: extra.map(n => ({ key: `plugin:${n.key}`, label: n.label, icon: Plug, url: n.url, external: /^https:\/\//.test(n.url) })) });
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
const flat = computed(() => groups.value.flatMap(g => g.items.filter(i => !i.external).map(i => ({ ...i, group: g.group ?? 'Overview' }))));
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
    mobile = window.matchMedia('(max-width: 900px)');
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
    <div class="cx" :class="{ 'is-collapsed': collapsed, 'is-drawer-open': drawer }">
        <aside id="cx-sidebar" class="cx-sidebar" aria-label="Admin">
            <button ref="drawerClose" type="button" class="cx-icon-btn cx-mobile-only" :aria-label="t('Close navigation')" @click="drawer = false">
                <X :size="19" aria-hidden="true" />
            </button>
            <Link class="cx-brand" :href="urls.overview">
                <img v-if="site.logo" :src="site.logo" alt="">
                <span v-else class="cx-brand-mark"><Clapperboard :size="18" /></span>
                <span class="cx-brand-text"><span>{{ site.name }}</span><small>{{ t('Control center') }}</small></span>
            </Link>
            <nav class="cx-nav" :aria-label="t('Admin navigation')">
                <p v-if="navigationError" class="cx-nav-error" role="alert">Could not save navigation. Try again.</p>
                <div v-if="pinned.length" class="cx-nav-section" :aria-label="t('Favorites')">
                    <p class="cx-nav-group cx-favorites-heading"><Star :size="13" aria-hidden="true" /> {{ t('Favorites') }}</p>
                    <AdminNavItem v-for="item in pinned" :key="item.key" :item="item" :active="item.key === activeNav"
                        :current-page="item.key === activeNav" :pinned="true" :can-pin="true" :saving="navigationSaving"
                        :badge="badges[item.badge ?? item.key]" :collapsed="collapsed" @pin="toggleFavorite(item)" />
                </div>
                <div v-for="group in groups" :key="group.id" class="cx-nav-section">
                    <button v-if="group.group" type="button" class="cx-nav-group cx-nav-group-toggle" :class="{ 'is-active': groupActive(group) }"
                        :aria-expanded="groupOpen(group)" :aria-controls="'cx-nav-' + group.id"
                        :disabled="navigationSaving || !page.props.adminNavigation?.saveUrl" @click="toggleGroup(group)">
                        <span>{{ t(group.label ?? group.group) }}<span v-if="!groupOpen(group) && groupHasWaiting(group)" class="cx-nav-count" aria-label="Contains waiting items">•</span></span><component :is="groupOpen(group) ? ChevronDown : ChevronRight" :size="15" aria-hidden="true" />
                    </button>
                    <div v-show="groupOpen(group)" :id="'cx-nav-' + group.id" class="cx-nav-items">
                        <AdminNavItem v-for="item in group.items" :key="item.key" :item="item" :active="item.key === activeNav"
                            :current-page="item.key === activeNav && !pinnedKeys.has(item.key)" :pinned="pinnedKeys.has(item.key)"
                            :can-pin="!!page.props.adminNavigation?.saveUrl && !item.key.startsWith('plugin:')"
                            :saving="navigationSaving || (!pinnedKeys.has(item.key) && pinned.length >= 20)"
                            :badge="badges[item.badge ?? item.key]" :collapsed="collapsed" @pin="toggleFavorite(item)" />
                    </div>
                </div>
            </nav>
            <div class="cx-sidebar-foot">
                <Link class="cx-nav-link" :href="urls.home" :title="collapsed ? t('Member view') : undefined">
                    <ArrowDownLeft :size="18" aria-hidden="true" /><span class="cx-nav-label">{{ t('Member view') }}</span>
                </Link>
                <button type="button" class="cx-nav-link cx-desktop-only" style="border: 0; background: none; cursor: pointer; font: inherit; width: 100%"
                    :aria-expanded="!collapsed" aria-controls="cx-sidebar" @click="toggleCollapsed">
                    <component :is="collapsed ? ChevronsRight : ChevronsLeft" :size="18" aria-hidden="true" />
                    <span class="cx-nav-label">{{ collapsed ? t('Expand sidebar') : t('Collapse sidebar') }}</span>
                </button>
            </div>
        </aside>
        <div v-if="drawer" class="cx-scrim" aria-hidden="true" @click="drawer = false" />
        <div class="cx-main" :inert="drawer">
            <header class="cx-topbar">
                <button type="button" class="cx-icon-btn cx-mobile-only" ref="drawerTrigger" :aria-label="t('Open navigation')" aria-controls="cx-sidebar" :aria-expanded="drawer" @click="drawer = !drawer">
                    <component :is="drawer ? X : Menu" :size="19" />
                </button>
                <button v-if="urls.adminSearch" type="button" class="cx-search-trigger" aria-haspopup="dialog" @click="palette = true">
                    <Search :size="16" aria-hidden="true" /><span>{{ t('Search members, pages…') }}</span><kbd class="cx-kbd">{{ isMac ? '⌘' : 'Ctrl' }} K</kbd>
                </button>
                <div class="cx-topbar-end">
                    <button type="button" class="cx-icon-btn" :aria-label="theme === 'dark' ? t('Use light mode') : t('Use dark mode')" :title="theme === 'dark' ? 'Light mode' : 'Dark mode'" :disabled="themeSaving" :aria-busy="themeSaving" @click="switchTheme">
                        <component :is="theme === 'dark' ? Sun : Moon" :size="18" />
                    </button>
                    <small v-if="themeFailed" role="alert">Could not save your theme preference. Try again.</small>
                    <div class="cx-menu" @keydown.esc="closeAccountMenu">
                        <button ref="accountMenuTrigger" type="button" class="cx-menu-trigger" :aria-label="t(':initials :name :role account menu', { initials: initials(viewer.name), name: viewer.name, role: viewerRole })" aria-controls="cx-account-menu" :aria-expanded="menu" @click="menu = !menu">
                            <span class="cx-avatar" aria-hidden="true">{{ initials(viewer.name) }}</span>
                            <span class="cx-menu-who"><span>{{ viewer.name }}</span><small>{{ viewerRole }}</small></span>
                        </button>
                        <div v-show="menu" id="cx-account-menu" class="cx-popover">
                            <Link :href="urls.account"><UserRound :size="16" aria-hidden="true" /> My account</Link>
                            <Link :href="urls.home"><ArrowDownLeft :size="16" aria-hidden="true" /> {{ t('Member view') }}</Link>
                            <Link v-if="urls.roles" :href="urls.roles"><ShieldCheck :size="16" aria-hidden="true" /> Roles &amp; permissions</Link>
                            <hr>
                            <form :action="urls.logout" method="post">
                                <input type="hidden" name="_token" :value="page.props.csrfToken">
                                <button><LogOut :size="16" aria-hidden="true" /> Sign out</button>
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
                    <Github :size="16" aria-hidden="true" /><span>GitHub</span><span class="sr-only"> — {{ t('Source code') }}</span>
                </a>
            </footer>
        </div>
        <CommandPalette v-if="urls.adminSearch" :open="palette" :pages="flat" :search-url="urls.adminSearch" @close="palette = false" />
    </div>
</template>
