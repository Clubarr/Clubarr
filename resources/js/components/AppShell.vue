<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowDownLeft, CircleHelp, Clapperboard, Gauge, House, ListChecks, LogOut, MessagesSquare, PanelsTopLeft, Plug, Search, Server, Sparkles, Star, Ticket, UserRound, Users } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import NavBadge from './NavBadge.vue';
import AdminLayout from './admin/AdminLayout.vue';

const props = defineProps({ title: String, site: Object, viewer: Object, urls: Object, current: String });
const admin = computed(() => !['home', 'access', 'find', 'requests', 'stats', 'wishes', 'club', 'help', 'devices', 'invite', 'account'].includes(props.current));
const nav = computed(() => admin.value
    ? [
        { key: 'overview', label: 'Overview', icon: Gauge, url: props.urls.overview, inertia: true },
        { key: 'invitations', label: 'Invitations', icon: Ticket, url: props.urls.invitations, inertia: true },
        { key: 'members', label: 'Members', icon: Users, url: props.urls.members, inertia: true },
        { key: 'admin-tickets', label: 'Support', icon: MessagesSquare, url: props.urls.adminTickets, inertia: true },
        { key: 'admin-applications', label: 'Admissions', icon: UserRound, url: props.urls.adminApplications, inertia: true },
        ...(props.urls.servers ? [{ key: 'servers', label: 'Media servers', icon: Server, url: props.urls.servers, inertia: true }] : []),
        ...(props.urls.integrations ? [{ key: 'integrations', label: 'Integrations', icon: Plug, url: props.urls.integrations, inertia: true }] : []),
        ...(props.urls.requestSettings ? [{ key: 'request-settings', label: 'Request settings', icon: Sparkles, url: props.urls.requestSettings, inertia: true }] : []),
        ...(props.urls.adminStatistics ? [{ key: 'admin-statistics', label: 'Statistics', icon: Gauge, url: props.urls.adminStatistics, inertia: true }] : []),
        ...(props.urls.audit ? [{ key: 'audit', label: 'Audit log', icon: ListChecks, url: props.urls.audit, inertia: true }] : []),
        { key: 'management', label: 'Management', icon: PanelsTopLeft, url: props.urls.admin, inertia: true },
        { key: 'home', label: 'Member view', icon: ArrowDownLeft, url: props.urls.home, inertia: true },
    ]
    : [
        { key: 'home', label: 'Home', icon: House, url: props.urls.home, inertia: true },
        { key: 'access', label: 'My access', icon: Clapperboard, url: props.urls.access, inertia: true },
        ...(props.urls.find ? [{ key: 'find', label: 'Find titles', icon: Search, url: props.urls.find, inertia: true }] : []),
        ...(props.urls.requests ? [{ key: 'requests', label: 'Requests', icon: Sparkles, url: props.urls.requests, inertia: true }] : []),
        { key: 'stats', label: 'Statistics', icon: Gauge, url: props.urls.stats, inertia: true },
        { key: 'club', label: 'Club', icon: MessagesSquare, url: props.urls.club, inertia: true },
        ...(props.urls.wishes ? [{ key: 'wishes', label: 'Wishes', icon: Star, url: props.urls.wishes, inertia: true }] : []),
        { key: 'help', label: 'Help', icon: CircleHelp, url: props.urls.help, inertia: true },
        ...(props.viewer.admin ? [{ key: 'overview', label: 'Admin', icon: PanelsTopLeft, url: props.urls.overview, inertia: true }] : []),
    ]);
const page = usePage();
const badges = ref(page.props.navigationBadges ?? {});
provide('navigationBadges', badges);
function navigationUrl(item) {
    if (item.key === 'help') return badges.value.helpLink ?? item.url;
    if (item.key === 'admin-tickets' && badges.value.tickets === badges.value['admin-tickets']) {
        return badges.value.ticketsLink ?? item.url;
    }
    return item.url;
}
let polling;
let pending;
watch(() => page.props.navigationBadges, value => {
    pending?.abort();
    badges.value = value ?? {};
});
async function refreshBadges() {
    if (pending || document.hidden || !props.urls.navigationUpdates) return;
    const request = new AbortController();
    pending = request;
    try {
        const response = await fetch(props.urls.navigationUpdates, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok || response.redirected) return;
        const values = await response.json();
        if (!request.signal.aborted) badges.value = values;
    } catch {
        // Keep the last counts while temporarily offline.
    } finally {
        if (pending === request) pending = null;
    }
}
onMounted(() => {
    polling = setInterval(refreshBadges, 30000);
    document.addEventListener('visibilitychange', refreshBadges);
    window.addEventListener('focus', refreshBadges);
});
onUnmounted(() => {
    clearInterval(polling);
    pending?.abort();
    document.removeEventListener('visibilitychange', refreshBadges);
    window.removeEventListener('focus', refreshBadges);
});
const activeNav = computed(() => {
    if (['admin-extensions', 'admin-wishes', 'club-moderation'].includes(props.current)) return 'admin-tickets';
    if (props.current === 'admin-waitlist') return 'admin-applications';
    if (['devices', 'invite'].includes(props.current)) return 'access';
    return props.current;
});
const initials = computed(() => props.viewer.name.trim().split(/\s+/).slice(0, 2).map(part => part[0] ?? '').join('').toUpperCase());
</script>

<template>
    <AdminLayout v-if="admin" :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current"><slot /></AdminLayout>
    <template v-else>
    <Head :title="`${title} · ${site.name}`" />
    <a class="skip" href="#content">Skip to content</a>
    <div class="workspace">
        <aside class="sidebar">
            <Link class="brand" :href="admin ? urls.overview : urls.home">
                <img v-if="site.logo" class="brand-mark" :src="site.logo" alt="">
                <span v-else class="brand-icon"><Clapperboard :size="20" /></span>
                <span>{{ site.name }}</span>
            </Link>
            <nav aria-label="Main navigation">
                <component :is="item.inertia ? Link : 'a'" v-for="item in nav" :key="item.key" :href="navigationUrl(item)"
                    class="nav-link" :aria-current="item.key === activeNav ? 'page' : undefined">
                    <component :is="item.icon" :size="18" /> <span>{{ item.label }}</span>
                    <NavBadge class="nav-count" :count="badges[item.key]" />
                </component>
            </nav>
            <div class="sidebar-account">
                <Link class="user" :href="urls.account" aria-label="My page">
                    <span class="avatar" aria-hidden="true">{{ initials }}</span>
                    <span>{{ viewer.name }}</span>
                </Link>
                <form :action="urls.logout" method="post">
                    <input type="hidden" name="_token" :value="page.props.csrfToken">
                    <button class="icon-button" aria-label="Sign out"><LogOut :size="17" /></button>
                </form>
            </div>
        </aside>
        <main class="content" id="content">
            <div class="mobile-account">
                <Link :href="urls.account" aria-label="My account"><UserRound :size="18" /></Link>
                <form :action="urls.logout" method="post">
                    <input type="hidden" name="_token" :value="page.props.csrfToken">
                    <button class="icon-button" aria-label="Sign out"><LogOut :size="17" /></button>
                </form>
            </div>
            <slot />
            <footer class="workspace-version">Clubarr {{ site.version }}</footer>
        </main>
    </div>
    </template>
</template>

<style scoped>
.nav-count { margin-inline-start: auto; }
</style>
