<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { BarChart3, CircleHelp, Compass, Gift, Megaphone, Play, Search, Wrench } from 'lucide-vue-next';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import HomeRequest from '../components/member/HomeRequest.vue';
import HomeWatchStats from '../components/member/HomeWatchStats.vue';
import QuotaSummary from '../components/member/requests/QuotaSummary.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import MxTicket from '../components/member/MxTicket.vue';
import ServerTile from '../components/member/ServerTile.vue';
import TitleRail from '../components/member/TitleRail.vue';
import { mark, t, tc } from '../support/i18n.js';
import { accountOverview, portalVisible } from '../support/memberPortalV3.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    accounts: Array, membership: Object, warnings: Array, onboardingPending: Boolean,
    announcements: Array, maintenance: Array, readyRequests: Number, requestQuota: Object,
    recentRequests: Array, resume: Array, stats: Object, fresh: Array, upcoming: Array,
});

const firstName = computed(() => (props.viewer?.name ?? '').trim().split(/\s+/)[0] ?? '');
const watchable = computed(() => props.accounts.filter(account => account.watch));
const hasActive = computed(() => props.accounts.some(account => account.status === 'active'));
const m = computed(() => props.membership);
const showMembershipTicket = computed(() => m.value.state !== 'none' || props.accounts.length > 0 || m.value.canAskForTime);
const noServerHelp = computed(() => props.accounts.length ? null : props.warnings.find(warning => warning.key === 'no_servers' && warning.action?.kind === 'help')?.action?.url);
const overview = computed(() => accountOverview(props.accounts));
const showDiscovery = computed(() => portalVisible(props.site?.portal, 'discovery'));
const showStatistics = computed(() => portalVisible(props.site?.portal, 'statistics'));

const ticket = computed(() => {
    const state = m.value.state;
    if (state === 'expired') return { tone: 'fail', title: t('Your access has ended'), body: m.value.expires ? t('It ended on :date.', { date: m.value.expires }) : null };
    if (state === 'paused') return { tone: 'muted', title: t('Your access is paused'), body: m.value.pausedUntil ? t('It starts again on :date.', { date: m.value.pausedUntil }) : null };
    if (state === 'none') return { tone: 'muted', title: t('You are not on a server yet'), body: t('Open your invitation link, or ask the club for one.') };
    const servers = m.value.servers > 0 ? tc('{1} You can watch on one server.|[2,*] You can watch on :count servers.', m.value.servers) : t('None of your servers is ready to watch yet.');
    if (state === 'unlimited') return { tone: 'accent', title: t('Member of :site', { site: props.site?.name ?? '' }), body: `${t('Your membership has no end date.')} ${servers}`, stub: m.value.servers || null, stubLabel: tc('{1} server|[2,*] servers', m.value.servers) };
    return {
        tone: state === 'ending' ? 'warn' : 'accent',
        title: t('Member until :date', { date: m.value.expires }),
        body: servers,
        stub: m.value.daysLeft,
        stubLabel: tc('{0} last day|{1} day left|[2,*] days left', m.value.daysLeft ?? 0),
    };
});

const WARNINGS = {
    expired: () => [t('Your access has ended'), t('Ask for more time to keep watching.')],
    ending: w => [tc('{0} Your access ends today|{1} Your access ends tomorrow|[2,*] Your access ends in :count days', w.params.days), t('Ask for more time before it ends.')],
    extension_pending: () => [t('Your request for more time is waiting'), t('The club will answer soon. You can keep watching until then.')],
    paused: w => [t('Your access is paused until :date', { date: w.params.date }), null],
    no_servers: () => [t('No media server yet'), t('When your invitation is used, your servers show up here.')],
    setup: w => [t('Finish setting up :server', { server: w.params.server }), t('One step is left before you can watch.')],
    unavailable: w => [t(':server is unavailable right now', { server: w.params.server }), t('The club is working on it. Try again later.')],
};
const ACTIONS = { ask_time: mark('Ask for more time'), help: mark('Contact the club'), account: mark('My account'), setup: mark('Finish setup') };
const notices = computed(() => props.warnings.filter(warning => !['expired', 'paused'].includes(warning.key) && !(warning.key === 'no_servers' && !props.accounts.length && (!warning.action || (warning.action.kind === 'help' && warning.action.url === noServerHelp.value)))).map(warning => {
    const [title, body] = (WARNINGS[warning.key] ?? (() => [warning.key, null]))(warning);
    return { ...warning, title, body, actionLabel: warning.action ? t(ACTIONS[warning.action.kind] ?? mark('Open')) : null };
}));

const quickActions = computed(() => [
    props.requestQuota?.canSubmit ? { key: 'request', label: t('Request a title'), icon: Compass, url: props.urls.requests } : null,
    hasActive.value && props.urls.find && portalVisible(props.site?.portal, 'library') ? { key: 'find', label: t('Where can I watch it?'), icon: Search, url: props.urls.find } : null,
    showStatistics.value && props.urls.stats ? { key: 'stats', label: t('Statistics'), icon: BarChart3, url: props.urls.stats } : null,
    props.urls.inviteFriend ? { key: 'invite', label: t('Invite a friend'), icon: Gift, url: props.urls.inviteFriend } : null,
    { key: 'help', label: t('Get help'), icon: CircleHelp, url: props.urls.help },
].filter(action => action?.url));

</script>

<template>
    <AppShell :title="t('Home')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="portal-hero">
            <div class="portal-hero-content">
                <span class="portal-eyebrow">{{ site.name }} · {{ t('Member portal') }}</span>
                <h1>{{ firstName ? t('Welcome back, :name', { name: firstName }) : t('Welcome back') }}</h1>
                <p>{{ t('Your media, requests and membership in one place.') }}</p>
                <div class="portal-hero-actions">
                    <a v-if="watchable.length" class="mx-btn mx-btn-primary" :href="watchable[0].watch" target="_blank" rel="noopener noreferrer"><Play :size="18" aria-hidden="true" />{{ t('Watch on :server', { server: watchable[0].name }) }}<span class="mx-sr"> {{ t('(opens in a new tab)') }}</span></a>
                    <Link v-if="requestQuota?.canSubmit && requestQuota.remaining !== 0 && urls.requests" class="mx-btn" :href="urls.requests"><Compass :size="18" aria-hidden="true" />{{ t('Request a title') }}</Link>
                    <Link class="mx-btn" :href="urls.access">{{ t('My access') }}</Link>
                </div>
            </div>
            <div class="portal-overview" role="group" :aria-label="t('Your access at a glance')">
                <div><strong>{{ overview.total }}</strong><span>{{ t('Linked accounts') }}</span></div>
                <div><strong>{{ overview.watchable }}</strong><span>{{ t('Ready to watch') }}</span></div>
                <div><strong>{{ overview.pending }}</strong><span>{{ t('Setup pending') }}</span></div>
            </div>
        </header>

        <div class="home-top" :class="{ 'without-ticket': !showMembershipTicket }">
            <MxTicket v-if="showMembershipTicket" :title="ticket.title" :tone="ticket.tone" :stub="ticket.stub" :stub-label="ticket.stubLabel">
                <p v-if="ticket.body">{{ ticket.body }}</p>
                <template v-if="watchable.length || m.canAskForTime" #actions>
                    <a v-for="account in watchable" :key="account.id" class="mx-btn mx-btn-small" :href="account.watch" target="_blank" rel="noopener noreferrer">
                        <Play :size="16" aria-hidden="true" />{{ t('Watch on :server', { server: account.name }) }}
                    </a>
                    <Link v-if="m.canAskForTime" class="mx-btn mx-btn-small" :href="`${urls.access}#extension`">{{ t('Ask for more time') }}</Link>
                </template>
            </MxTicket>
            <nav class="home-actions" :aria-label="t('Quick actions')">
                <Link v-for="action in quickActions" :key="action.key" :href="action.url" class="home-action">
                    <component :is="action.icon" :size="20" aria-hidden="true" />
                    <span>{{ action.label }}</span>
                </Link>
            </nav>
        </div>

        <div v-if="notices.length || announcements.length || readyRequests || onboardingPending" class="home-notices">
            <MxNotice v-if="onboardingPending" tone="info" :title="t('Finish getting started')">
                <p>{{ t('A few steps are left before you can watch everywhere you want.') }}</p>
                <template #actions><Link class="mx-btn mx-btn-small mx-btn-primary" :href="urls.start">{{ t('Continue') }}</Link></template>
            </MxNotice>
            <MxNotice v-for="notice in notices" :key="notice.key + (notice.params.server ?? '')" :tone="notice.tone" :title="notice.title">
                <p v-if="notice.body">{{ notice.body }}</p>
                <template v-if="notice.action" #actions>
                    <Link class="mx-btn mx-btn-small" :href="notice.action.url">{{ notice.actionLabel }}</Link>
                </template>
            </MxNotice>
            <MxNotice v-if="readyRequests" tone="ok" :title="tc('{1} A request is ready to watch|[2,*] :count requests are ready to watch', readyRequests)">
                <template #actions><Link class="mx-btn mx-btn-small" :href="`${urls.requests}#history-heading`">{{ t('My requests') }}</Link></template>
            </MxNotice>
            <MxNotice v-for="announcement in announcements" :key="`a${announcement.id}`" tone="info" :title="announcement.title">
                <p class="home-pre">{{ announcement.body }}</p>
            </MxNotice>
        </div>

        <MxSection v-if="resume !== null && hasActive" id="resume" :title="t('Continue watching')">
            <Deferred data="resume">
                <template #fallback><MxSkeleton :posters="6" /></template>
                <TitleRail v-if="resume?.length" :items="resume" :label="t('Continue watching')" />
                <p v-else class="mx-muted">{{ t('Nothing in progress right now.') }}</p>
            </Deferred>
        </MxSection>

        <div class="mx-split">
            <div class="home-main">
                <MxSection id="servers" :title="t('Your servers')">
                    <template #actions><Link class="mx-btn mx-btn-small" :href="urls.access">{{ t('Manage access') }}</Link></template>
                    <div v-if="accounts.length" class="mx-grid" style="--mx-col: 15rem">
                        <ServerTile v-for="account in accounts" :key="account.id" :account="account" />
                    </div>
                    <MxEmpty v-else compact :title="t('No servers connected')" :body="t('Open your invitation link or enter the code to get access.')">
                        <Link class="mx-btn mx-btn-small" :href="urls.join">{{ t('Enter invitation code') }}</Link>
                        <Link v-if="noServerHelp" class="mx-btn mx-btn-small" :href="noServerHelp">{{ t('Contact the club') }}</Link>
                    </MxEmpty>
                </MxSection>

                <Deferred v-if="showDiscovery" data="fresh">
                    <template #fallback><MxSkeleton :posters="6" :label="t('Loading new titles…')" /></template>
                    <MxSection v-if="fresh?.length" id="fresh" :title="t('New on your servers')">
                        <TitleRail :items="fresh.map(item => ({ ...item, detail: item.server }))" :label="t('New on your servers')" />
                    </MxSection>
                </Deferred>

                <Deferred v-if="showDiscovery" data="upcoming">
                    <template #fallback><span /></template>
                    <MxSection v-if="upcoming?.length" id="upcoming" :title="t('Coming soon')" :intro="t('Expected on the servers in the next two weeks.')">
                        <TitleRail :items="upcoming.map(item => ({ ...item, detail: `${item.date} · ${item.detail}`.replace(/ · $/, '') }))" :label="t('Coming soon')" />
                    </MxSection>
                </Deferred>
            </div>

            <aside class="home-side" :aria-label="t('Your activity')">
                <section v-if="requestQuota" class="mx-card home-card" aria-labelledby="home-requests">
                    <div class="mx-section-head">
                        <h2 id="home-requests">{{ t('Requests') }}</h2>
                        <Link class="mx-btn mx-btn-small" :href="urls.requests">{{ t('All requests') }}</Link>
                    </div>
                    <QuotaSummary v-if="requestQuota.canSubmit" :remaining="requestQuota.remaining" :limit="requestQuota.limit" :resets-at="requestQuota.resetsAt" />
                    <p v-else class="mx-muted">{{ t('Activate server access to send a request.') }}</p>
                    <Deferred data="recentRequests">
                        <template #fallback><MxSkeleton :lines="3" /></template>
                        <ul v-if="recentRequests?.length" class="home-requests">
                            <HomeRequest v-for="entry in recentRequests" :key="entry.key" :entry="entry" :requests-url="urls.requests" />
                        </ul>
                        <p v-else class="mx-muted mx-small">{{ t('You have not requested anything yet.') }}</p>
                    </Deferred>
                    <Link v-if="requestQuota.canSubmit && requestQuota.remaining !== 0" class="mx-btn mx-btn-primary" :href="urls.requests">{{ t('Request a title') }}</Link>
                </section>

                <section v-if="showStatistics && stats !== null && hasActive" class="mx-card home-card" aria-labelledby="home-stats">
                    <div class="mx-section-head">
                        <h2 id="home-stats">{{ t('Your month') }}</h2>
                        <Link class="mx-btn mx-btn-small" :href="urls.stats">{{ t('Statistics') }}</Link>
                    </div>
                    <Deferred data="stats">
                        <template #fallback><MxSkeleton :lines="2" /></template>
                        <HomeWatchStats v-if="stats" :stats="stats" />
                        <p v-else class="mx-muted mx-small">{{ t('Your watch time shows here once the club shares it.') }}</p>
                    </Deferred>
                </section>

                <section v-if="maintenance.length" class="mx-card home-card" aria-labelledby="home-maintenance">
                    <h2 id="home-maintenance" class="home-icon-title"><Wrench :size="18" aria-hidden="true" />{{ t('Planned maintenance') }}</h2>
                    <ul class="mx-list">
                        <li v-for="entry in maintenance" :key="entry.id">
                            <div class="mx-list-main"><strong style="white-space: normal">{{ entry.description }}</strong><span v-if="entry.note" class="mx-muted mx-small">{{ entry.note }}</span></div>
                        </li>
                    </ul>
                </section>

                <section v-if="!announcements.length && !maintenance.length" class="mx-card mx-card-flat home-card" aria-labelledby="home-news">
                    <h2 id="home-news" class="home-icon-title"><Megaphone :size="18" aria-hidden="true" />{{ t('News from the club') }}</h2>
                    <p class="mx-muted mx-small">{{ t('Nothing new from the club right now.') }}</p>
                </section>
            </aside>
        </div>
    </AppShell>
</template>

<style scoped>
.portal-hero { position: relative; isolation: isolate; overflow: hidden; display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); align-items: end; gap: clamp(1.25rem, 3vw, 2.5rem); padding: clamp(1.25rem, 4vw, 3rem); border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); background: linear-gradient(120deg, var(--mx-surface) 10%, color-mix(in srgb, var(--mx-accent-text) 9%, var(--mx-surface)) 100%); }
.portal-hero::before { content: ''; pointer-events: none; position: absolute; z-index: -1; inset: 0; background: radial-gradient(ellipse at 90% 5%, color-mix(in srgb, var(--mx-accent-text) 15%, transparent), transparent 60%); }
.portal-hero-content { grid-template-columns: minmax(0, 1fr); min-width: 0; display: grid; gap: .75rem; align-content: start; }
.portal-eyebrow { font-size: .75rem; letter-spacing: .12em; font-weight: 700; text-transform: uppercase; color: var(--mx-accent-text); overflow-wrap: anywhere; }
.portal-hero h1 { font-size: clamp(1.9rem, 4.5vw, 3.5rem); line-height: 1.1; letter-spacing: -.035em; margin: 0; overflow-wrap: anywhere; color: var(--mx-text); }
.portal-hero p { color: var(--mx-text); margin: 0; max-width: 42ch; }
.portal-hero-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .55rem; }
.portal-hero-actions .mx-btn { min-height: max(2.75rem, var(--mx-button-height)); max-width: 100%; white-space: normal; overflow-wrap: anywhere; text-align: center; padding-block: .4rem; border-radius: var(--mx-button-radius); }
.portal-overview { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
.portal-overview > div { background: var(--mx-surface); border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); padding: .8rem .65rem; display: grid; gap: .25rem; min-width: 0; }
.portal-overview strong { font-size: clamp(1.4rem, 3vw, 2.15rem); font-variant-numeric: tabular-nums; color: var(--mx-text); }
.portal-overview span { font-size: .78rem; color: var(--mx-text); overflow-wrap: anywhere; }
.portal-hero-actions .mx-btn svg, .home-top .mx-btn svg { flex: none; }
@media (max-width: 420px) {
    .portal-overview { grid-template-columns: minmax(0, 1fr); }
    .portal-overview > div { grid-template-columns: 2rem 1fr; align-items: center; padding: .35rem .65rem; }
}
@media (max-width: 860px) { .portal-hero { grid-template-columns: minmax(0, 1fr); } }
@media (prefers-reduced-motion: no-preference) { .home-action { transition: transform 160ms ease, border-color 160ms ease; } .home-action:hover { transform: translateY(-2px); } }
:global([data-theme-motion="off"]) .home-action { transition: none; transform: none; }
.home-top { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); align-items: stretch; }
.home-top.without-ticket { grid-template-columns: minmax(0, 1fr); }
.home-top.without-ticket .home-actions { grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); }
.home-actions { display: grid; gap: .6rem; grid-template-columns: repeat(2, minmax(0, 1fr)); align-content: start; }
.home-action { display: flex; align-items: center; gap: .7rem; min-height: 3.25rem; padding: .6rem .9rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); background: var(--mx-surface); color: var(--mx-text); font-weight: 600; font-size: .9375rem; text-decoration: none; }
.home-action:hover { border-color: var(--mx-control); }
.home-action span { min-width: 0; overflow-wrap: anywhere; }
.home-action svg { flex: none; color: var(--mx-accent-text); }
.home-notices { display: grid; gap: .75rem; }
.home-main, .home-side { display: grid; gap: clamp(1.5rem, 3vw, 2.25rem); align-content: start; min-width: 0; }
.home-side { gap: 1rem; }
.home-card { display: grid; gap: .9rem; }
.home-requests { margin: 0; padding: 0; list-style: none; }
.home-icon-title { display: flex; align-items: center; gap: .5rem; }
.home-icon-title svg { color: var(--mx-accent-text); }
.home-top :deep(.mx-ticket-main) { overflow-wrap: anywhere; }
.home-top :deep(.mx-ticket-actions .mx-btn) { max-width: 100%; white-space: normal; overflow-wrap: anywhere; text-align: center; padding-block: .4rem; border-radius: var(--mx-button-radius); min-height: max(2.75rem, var(--mx-button-height)); }
.home-pre { white-space: pre-line; }
@media (max-width: 860px) { .home-top { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 540px) {
    .home-top :deep(.mx-ticket) { grid-template-columns: minmax(0, 1fr); mask: none; -webkit-mask: none; }
    .home-top :deep(.mx-ticket-stub) { display: flex; justify-content: flex-start; align-items: baseline; gap: .5rem; min-width: 0; padding: .8rem 1.25rem; border-left: 0; border-top: 2px dashed color-mix(in srgb, currentColor 45%, transparent); }
    .home-top :deep(.mx-ticket-stub strong) { font-size: 1.5rem; }
    .home-top :deep(.mx-ticket-actions) { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); }
    .home-actions { gap: .5rem; }
    .home-action { min-height: 2.9rem; padding: .5rem .65rem; font-size: .875rem; }
}
</style>
