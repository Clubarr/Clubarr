<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Activity, ArrowDownLeft, ChartColumn, ChartLine, ChevronsLeft, ChevronsRight, Clapperboard, DatabaseBackup, FileChartColumn, Gauge, HeartPulse, Inbox, KeyRound, Languages, ListChecks, ListTodo, LogOut, Menu, MessagesSquare, Moon, PanelsTopLeft, Plug, Radio, Search, Server, Settings, ShieldAlert, ShieldCheck, Siren, Sparkles, Sun, Ticket, UserRound, Users, Webhook, Workflow, X } from 'lucide-vue-next';
import { computed, inject, onMounted, onUnmounted, ref } from 'vue';
import { initials } from '../../support/format.js';
import { useAccountTheme } from '../../support/accountTheme.js';
import CommandPalette from './CommandPalette.vue';

const props = defineProps({ title: String, site: Object, viewer: Object, urls: Object, current: String });
const page = usePage();
const badges = inject('navigationBadges', ref({}));

// Every link appears only when the server gave its address, and it gives an
// address only for what the viewer's role may open.
const groups = computed(() => {
    const u = props.urls;
    const items = [
        { group: null, items: [{ key: 'overview', label: 'Overview', icon: Gauge, url: u.overview }] },
        { group: 'People', items: [
            { key: 'members', label: 'Members', icon: Users, url: u.members },
            { key: 'invitations', label: 'Invitations', icon: Ticket, url: u.invitations },
            { key: 'admin-applications', label: 'Admissions', icon: UserRound, url: u.adminApplications },
            { key: 'admin-tickets', label: 'Support', icon: MessagesSquare, url: badges.value.tickets === badges.value['admin-tickets'] ? (badges.value.ticketsLink ?? u.adminTickets) : u.adminTickets },
            { key: 'roles', label: 'Roles', icon: KeyRound, url: u.roles },
        ] },
        { group: 'Media', items: [
            { key: 'servers', label: 'Media servers', icon: Server, url: u.servers },
            { key: 'integrations', label: 'Integrations', icon: Plug, url: u.integrations },
            { key: 'request-settings', label: 'Request settings', icon: Sparkles, url: u.requestSettings },
            { key: 'request-queue', label: 'Request queue', icon: Inbox, url: u.requestQueue, badge: 'request-settings' },
            { key: 'admin-statistics', label: 'Statistics', icon: ChartColumn, url: u.adminStatistics },
        ] },
        { group: 'Insights', items: [
            { key: 'analytics', label: 'Analytics', icon: ChartLine, url: u.analytics },
            { key: 'analytics-live', label: 'Live activity', icon: Radio, url: u.live },
            { key: 'analytics-servers', label: 'Server health', icon: HeartPulse, url: u.analyticsServers },
            { key: 'alert-center', label: 'Alert center', icon: Siren, url: u.alertCenter },
            { key: 'reports', label: 'Reports', icon: FileChartColumn, url: u.reports },
        ] },
        { group: 'System', items: [
            { key: 'system', label: 'System health', icon: Activity, url: u.system },
            { key: 'plugins', label: 'Plugins', icon: Plug, url: u.plugins },
            { key: 'security', label: 'Security', icon: ShieldAlert, url: u.security },
            { key: 'languages', label: 'Languages', icon: Languages, url: u.languages },
            { key: 'webhooks', label: 'Webhooks', icon: Webhook, url: u.webhooks },
            { key: 'api-keys', label: 'API keys', icon: KeyRound, url: u.apiKeys },
            { key: 'jobs', label: 'Jobs & queues', icon: ListTodo, url: u.jobs },
            { key: 'workflows', label: 'Automation', icon: Workflow, url: u.workflows },
            { key: 'backups', label: 'Backups', icon: DatabaseBackup, url: u.backups },
            { key: 'audit', label: 'Audit log', icon: ListChecks, url: u.audit },
            { key: 'settings', label: 'Settings', icon: Settings, url: u.settings },
            { key: 'management', label: 'More tools', icon: PanelsTopLeft, url: u.admin },
        ] },
    ];
    const extra = (page.props.pluginNavigation ?? []).filter(n => n.url);
    if (extra.length) items.push({ group: 'From plugins', items: extra.map(n => ({ key: `plugin:${n.key}`, label: n.label, icon: Plug, url: n.url, external: /^https:\/\//.test(n.url) })) });
    return items.map(g => ({ ...g, items: g.items.filter(i => i.url) })).filter(g => g.items.length);
});
const flat = computed(() => groups.value.flatMap(g => g.items.filter(i => !i.external).map(i => ({ ...i, group: g.group ?? 'Overview' }))));
const known = computed(() => new Set(flat.value.map(i => i.key)));
const activeNav = computed(() => {
    const c = props.current;
    if (['admin-extensions', 'admin-wishes', 'club-moderation'].includes(c)) return 'admin-tickets';
    if (c === 'admin-waitlist') return 'admin-applications';
    if (c === 'member-groups') return 'members';
    if (['analytics-members', 'analytics-requests', 'analytics-automation'].includes(c)) return 'analytics';
    if (c === 'checks') return known.value.has('system') ? 'system' : 'management';
    return known.value.has(c) ? c : 'management';
});

const collapsed = ref(false);
const drawer = ref(false);
const menu = ref(false);
const palette = ref(false);
const { theme, saving: themeSaving, failed: themeFailed, switchTheme } = useAccountTheme('admin', page);

function toggleCollapsed() {
    collapsed.value = !collapsed.value;
    try { localStorage.setItem('cx-sidebar', collapsed.value ? 'collapsed' : 'open'); } catch { /* private mode */ }
}
function onKey(event) {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        palette.value = !palette.value;
    } else if (event.key === 'Escape') {
        drawer.value = false;
        menu.value = false;
    }
}
function closeMenu(event) {
    if (!event.target.closest?.('.cx-menu')) menu.value = false;
}
let stopNavigate;
onMounted(() => {
    try { collapsed.value = localStorage.getItem('cx-sidebar') === 'collapsed'; } catch { /* private mode */ }
    window.addEventListener('keydown', onKey);
    document.addEventListener('click', closeMenu);
    stopNavigate = router.on('navigate', () => { drawer.value = false; menu.value = false; });
});
onUnmounted(() => {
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
            <Link class="cx-brand" :href="urls.overview">
                <img v-if="site.logo" :src="site.logo" alt="">
                <span v-else class="cx-brand-mark"><Clapperboard :size="18" /></span>
                <span class="cx-brand-text"><span>{{ site.name }}</span><small>Control center</small></span>
            </Link>
            <nav class="cx-nav" aria-label="Admin navigation">
                <template v-for="group in groups" :key="group.group ?? 'top'">
                    <p v-if="group.group" class="cx-nav-group">{{ group.group }}</p>
                    <template v-for="item in group.items" :key="item.key">
                    <a v-if="item.external" class="cx-nav-link" :href="item.url" target="_blank" rel="noopener noreferrer" :title="collapsed ? item.label : undefined">
                        <component :is="item.icon" :size="18" aria-hidden="true" /><span class="cx-nav-label">{{ item.label }}</span><span class="sr-only"> (opens in a new tab)</span>
                    </a>
                    <Link v-else class="cx-nav-link" :href="item.url" :title="collapsed ? item.label : undefined"
                        :aria-current="item.key === activeNav ? 'page' : undefined">
                        <component :is="item.icon" :size="18" aria-hidden="true" />
                        <span class="cx-nav-label">{{ item.label }}</span>
                        <span v-if="badges[item.badge ?? item.key] > 0" class="cx-nav-count" :aria-label="`${badges[item.badge ?? item.key]} waiting`">
                            {{ badges[item.badge ?? item.key] > 99 ? '99+' : badges[item.badge ?? item.key] }}
                        </span>
                    </Link>
                    </template>
                </template>
            </nav>
            <div class="cx-sidebar-foot">
                <Link class="cx-nav-link" :href="urls.home" :title="collapsed ? 'Member view' : undefined">
                    <ArrowDownLeft :size="18" aria-hidden="true" /><span class="cx-nav-label">Member view</span>
                </Link>
                <button type="button" class="cx-nav-link cx-desktop-only" style="border: 0; background: none; cursor: pointer; font: inherit; width: 100%"
                    :aria-expanded="!collapsed" aria-controls="cx-sidebar" @click="toggleCollapsed">
                    <component :is="collapsed ? ChevronsRight : ChevronsLeft" :size="18" aria-hidden="true" />
                    <span class="cx-nav-label">{{ collapsed ? 'Expand sidebar' : 'Collapse sidebar' }}</span>
                </button>
            </div>
        </aside>
        <div v-if="drawer" class="cx-scrim" aria-hidden="true" @click="drawer = false" />
        <div class="cx-main">
            <header class="cx-topbar">
                <button type="button" class="cx-icon-btn cx-mobile-only" aria-label="Open navigation" aria-controls="cx-sidebar" :aria-expanded="drawer" @click="drawer = !drawer">
                    <component :is="drawer ? X : Menu" :size="19" />
                </button>
                <button v-if="urls.adminSearch" type="button" class="cx-search-trigger" aria-haspopup="dialog" @click="palette = true">
                    <Search :size="16" aria-hidden="true" /><span>Search members, pages…</span><kbd class="cx-kbd">{{ isMac ? '⌘' : 'Ctrl' }} K</kbd>
                </button>
                <div class="cx-topbar-end">
                    <button type="button" class="cx-icon-btn" :aria-label="theme === 'dark' ? 'Use light mode' : 'Use dark mode'" :title="theme === 'dark' ? 'Light mode' : 'Dark mode'"  :disabled="themeSaving" :aria-busy="themeSaving" @click="switchTheme">
                        <component :is="theme === 'dark' ? Sun : Moon" :size="18" />
                    </button>
                    <small v-if="themeFailed" role="alert">Could not save your theme preference. Try again.</small>
                    <div class="cx-menu">
                        <button type="button" class="cx-menu-trigger" aria-haspopup="menu" :aria-expanded="menu" @click="menu = !menu">
                            <span class="cx-avatar" aria-hidden="true">{{ initials(viewer.name) }}</span>
                            <span class="cx-menu-who"><span>{{ viewer.name }}</span><small>{{ (viewer.role ?? 'Admin').replace(/\s*\(.*\)$/, '') }}</small></span>
                        </button>
                        <div v-if="menu" class="cx-popover" role="menu">
                            <Link role="menuitem" :href="urls.account"><UserRound :size="16" aria-hidden="true" /> My account</Link>
                            <Link role="menuitem" :href="urls.home"><ArrowDownLeft :size="16" aria-hidden="true" /> Member view</Link>
                            <Link v-if="urls.roles" role="menuitem" :href="urls.roles"><ShieldCheck :size="16" aria-hidden="true" /> Roles &amp; permissions</Link>
                            <hr>
                            <form :action="urls.logout" method="post">
                                <input type="hidden" name="_token" :value="page.props.csrfToken">
                                <button role="menuitem"><LogOut :size="16" aria-hidden="true" /> Sign out</button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>
            <main id="content" class="cx-content" tabindex="-1">
                <slot />
            </main>
            <footer class="cx-footer">Clubarr {{ site.version }}</footer>
        </div>
        <CommandPalette v-if="urls.adminSearch" :open="palette" :pages="flat" :search-url="urls.adminSearch" @close="palette = false" />
    </div>
</template>
