<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { memberHomeIcons } from '../../theme/dashboard-icons.js';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import HomeRequest from '../components/member/HomeRequest.vue';
import HomeWatchStats from '../components/member/HomeWatchStats.vue';
import QuotaSummary from '../components/member/requests/QuotaSummary.vue';
import MxNotice from '../components/member/MxNotice.vue';
import AnnouncementBanner from '../components/member/AnnouncementBanner.vue';
import MxSection from '../components/member/MxSection.vue';
import MxSkeleton from '../components/member/MxSkeleton.vue';
import MxTicket from '../components/member/MxTicket.vue';
import ServerTile from '../components/member/ServerTile.vue';
import TitleRail from '../components/member/TitleRail.vue';
import ContextualMedia from '../components/shared/ContextualMedia.vue';
import { mark, t, tc } from '../support/i18n.js';
import { accountOverview, portalVisible } from '../support/memberPortalV3.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String,
    accounts: Array, membership: Object, warnings: Array, onboardingPending: Boolean,
    announcements: Array, maintenance: Array, readyRequests: Number, requestQuota: Object,
    recentRequests: Array, resume: Array, recentWatched: Array, stats: Object, fresh: Array, upcoming: Array,
});

const firstName = computed(() => (props.viewer?.name ?? '').trim().split(/\s+/)[0] ?? '');
const watchable = computed(() => props.accounts.filter(account => account.status === 'active' && account.watch));
const hasActive = computed(() => props.accounts.some(account => account.status === 'active'));
const m = computed(() => props.membership);
const showMembershipTicket = computed(() => m.value.state !== 'none' || props.accounts.length > 0 || m.value.canAskForTime);
const noServerHelp = computed(() => props.accounts.length ? null : props.warnings.find(warning => warning.key === 'no_servers' && warning.action?.kind === 'help')?.action?.url);
const overview = computed(() => accountOverview(props.accounts));
const showDiscovery = computed(() => portalVisible(props.site?.portal, 'discovery'));
const showStatistics = computed(() => portalVisible(props.site?.portal, 'statistics'));

const canSearch = computed(() => hasActive.value && props.urls.find && portalVisible(props.site?.portal, 'library'));
const newTitles = computed(() => showDiscovery.value ? (props.fresh ?? []).map(item => ({
    ...item, detail: item.server,
    href: canSearch.value && item.title.length >= 2 ? props.urls.find + '?q=' + encodeURIComponent(item.title) : undefined,
})) : []);
const featured = computed(() => {
    if (!hasActive.value) return null;
    return props.resume?.find(item => item.watch && item.poster) ?? newTitles.value.find(item => item.poster) ?? props.resume?.find(item => item.watch);
});
const artworkFailed = ref(false);
watch(() => featured.value?.poster, () => { artworkFailed.value = false; });
const hasMedia = computed(() => (hasActive.value && props.resume?.length) ||
    (showDiscovery.value && (props.fresh?.length || props.upcoming?.length || props.recentWatched?.length)));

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
    hasActive.value && props.urls.find && portalVisible(props.site?.portal, 'library') ? { key: 'find', label: t('Where can I watch it?'), icon: memberHomeIcons.find, url: props.urls.find } : null,
    showStatistics.value && props.urls.stats ? { key: 'stats', label: t('Statistics'), icon: memberHomeIcons.stats, url: props.urls.stats } : null,
    props.urls.inviteFriend ? { key: 'invite', label: t('Invite a friend'), icon: memberHomeIcons.invite, url: props.urls.inviteFriend } : null,
    { key: 'help', label: t('Get help'), icon: memberHomeIcons.help, url: props.urls.help },
].filter(action => action?.url));

</script>


const mediaOpen = ref(false);
const mediaItem = ref(null);
function openMedia(item) {
    mediaItem.value = item;
    mediaOpen.value = true;
}
function closeMedia() {
    mediaOpen.value = false;
}

<template>
    <AppShell :title="t('Home')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <form v-if="canSearch" class="home-search" role="search" :action="urls.find">
            <input class="mx-input" type="search" name="q" minlength="2" maxlength="100" required
                :aria-label="t('Film or series title')" :placeholder="t('Search films and series')">
            <button type="submit" class="mx-icon-btn" :aria-label="t('Search')"><component :is="memberHomeIcons.find" aria-hidden="true" /></button>
        </form>
        <div v-if="announcements.length" class="home-announcements">
            <AnnouncementBanner v-for="announcement in announcements" :key="announcement.id" :announcement="announcement" />
        </div>

        <header class="portal-hero" :class="{ 'is-artless': !featured?.poster || artworkFailed }">
            <div v-if="featured?.poster && !artworkFailed" class="hero-scene" aria-hidden="true">
                <img :src="featured.poster" alt="" @error="artworkFailed = true">
            </div>
            <div class="portal-hero-content">
                <span class="portal-eyebrow">{{ featured ? (featured.percent != null ? t('Continue watching') : t('New on your servers')) : site?.name }}</span>
                <h1>{{ featured?.title || (firstName ? t('Welcome back, :name', { name: firstName }) : t('Welcome back')) }}</h1>
                <p v-if="featured">{{ [featured.year, featured.server, featured.percent != null ? t(':percent% watched', { percent: featured.percent }) : null].filter(Boolean).join(' · ') }}</p>
                <p v-else>{{ t('Your media, requests and membership in one place.') }}</p>
                <div v-if="featured?.watch || featured?.href || watchable.length" class="portal-hero-actions">
                    <a v-if="featured?.watch" class="mx-btn mx-btn-primary" :href="featured.watch" target="_blank" rel="noopener noreferrer">
                        <component :is="memberHomeIcons.watch" aria-hidden="true" />{{ t('Watch now') }}<span class="mx-sr">{{ t('(opens in a new tab)') }}</span>
                    </a>
                    <Link v-else-if="featured?.href" class="mx-btn mx-btn-primary" :href="featured.href">
                        <component :is="memberHomeIcons.find" aria-hidden="true" />{{ t('Where can I watch it?') }}
                    </Link>
                    <a v-else-if="watchable.length === 1" class="mx-btn mx-btn-primary" :href="watchable[0].watch" target="_blank" rel="noopener noreferrer"><component :is="memberHomeIcons.watch" aria-hidden="true" />{{ t('Start watching') }}<span class="mx-sr"> · {{ watchable[0].name }}</span><span class="mx-sr"> {{ t('(opens in a new tab)') }}</span></a>
                    <a v-else-if="watchable.length > 1" class="mx-btn mx-btn-primary" href="#servers"><component :is="memberHomeIcons.watch" aria-hidden="true" />{{ t('Start watching') }}</a>
                </div>
            </div>
        </header>

        <div v-if="notices.length || readyRequests || onboardingPending" class="home-notices">
            <MxNotice v-if="onboardingPending" tone="info" :title="t('Finish getting started')">
                <p>{{ t('A few steps are left before you can watch everywhere you want.') }}</p>
                <template #actions><Link class="mx-btn mx-btn-small mx-btn-primary" :href="urls.start">{{ t('Continue') }}</Link>
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

            </MxNotice>
            <MxNotice v-for="notice in notices" :key="notice.key + (notice.params.server ?? '')" :tone="notice.tone" :title="notice.title">
                <p v-if="notice.body">{{ notice.body }}</p>
                <template v-if="notice.action" #actions>
                    <Link class="mx-btn mx-btn-small" :href="notice.action.url">{{ notice.actionLabel }}</Link>
                
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

            </MxNotice>
            <MxNotice v-if="readyRequests" tone="ok" :title="tc('{1} A request is ready to watch|[2,*] :count requests are ready to watch', readyRequests)">
                <template #actions><Link class="mx-btn mx-btn-small" :href="`${urls.requests}#history-heading`">{{ t('My requests') }}</Link>
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

            </MxNotice>
        </div>

        <div class="mx-split" :class="{ compact: !newTitles.length && !upcoming?.length }">
            <div class="home-main">
                <MxSection v-if="hasActive && (resume === undefined || resume?.length)" id="resume" :title="t('Continue watching')">
                    <Deferred data="resume">
                        <template #fallback><MxSkeleton :posters="6" />
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                        <!-- featured continue watching -->
                        <TitleRail v-if="resume?.length" :items="resume.map(i => ({...i, select: i}))" :label="t('Continue watching')" @select="openMedia" />
                    </Deferred>
                </MxSection>

                <Deferred v-if="showDiscovery && hasActive" data="recentWatched">
                    <template #fallback><span />
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                    <MxSection v-if="recentWatched?.length" id="recently-watched" :title="t('Recently watched')">
                        <TitleRail :label="t('Recently watched')" :items="recentWatched" @select="openMedia" />
                    </MxSection>
                </Deferred>

                <Deferred v-if="showDiscovery" data="fresh">
                    <template #fallback><MxSkeleton :posters="6" :label="t('Loading new titles…')" />
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                    <MxSection v-if="fresh?.length" id="fresh" :title="t('New on your servers')">
                        <TitleRail :items="newTitles" :label="t('New on your servers')" @select="openMedia" />
                    </MxSection>
                </Deferred>

                <Deferred v-if="showDiscovery" data="upcoming">
                    <template #fallback><span />
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                    <MxSection v-if="upcoming?.length" id="upcoming" :title="t('Coming soon')" :intro="t('Expected on the servers in the next two weeks.')">
                        <TitleRail :items="upcoming.map(item => ({ ...item, detail: `${item.date} · ${item.detail}`.replace(/ · $/, '') }))" :label="t('Coming soon')" />
                    </MxSection>
                </Deferred>
                <h2 v-if="!hasMedia && quickActions.length">{{ t('Explore your club') }}</h2>
                <nav v-if="quickActions.length" class="home-actions" :aria-label="t('Quick actions')">
                    <Link v-for="action in quickActions" :key="action.key" :href="action.url" class="home-action">
                        <component :is="action.icon" aria-hidden="true" />
                        <span>{{ action.label }}</span>
                    </Link>
                </nav>
            </div>

            <aside class="home-side" :aria-label="t('My access')">
                <div class="home-top">
                    <MxSection v-if="showMembershipTicket" id="membership" :title="t('Your membership')">
                        <MxTicket :level="3" :title="ticket.title" :tone="ticket.tone" :stub="ticket.stub" :stub-label="ticket.stubLabel">
                            <p v-if="ticket.body">{{ ticket.body }}</p>
                            <template #actions>
                                <Link class="mx-btn mx-btn-small" :href="urls.access">{{ t('Manage access') }}</Link>
                                <Link v-if="m.canAskForTime" class="mx-btn mx-btn-small" :href="`${urls.access}#extension`">{{ t('Ask for more time') }}</Link>
                            
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                        </MxTicket>
                    </MxSection>
                    <div v-if="overview.total" class="portal-overview" role="group" :aria-label="t('Your access at a glance')">
                        <div><strong>{{ overview.total }}</strong><span>{{ t('Linked accounts') }}</span></div>
                        <div><strong>{{ overview.watchable }}</strong><span>{{ t('Ready to watch') }}</span></div>
                        <div><strong>{{ overview.pending }}</strong><span>{{ t('Setup pending') }}</span></div>
                    </div>
                    <MxSection id="servers" :title="t('Your servers')">
                        <template v-if="!showMembershipTicket" #actions><Link class="mx-btn mx-btn-small" :href="urls.access">{{ t('Manage access') }}</Link>
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                        <div v-if="accounts.length" class="mx-grid home-server-grid">
                            <ServerTile v-for="account in accounts" :key="account.id" :account="account" />
                        </div>
                        <MxEmpty v-else compact :title="t('No servers connected')" :body="t('Open your invitation link or enter the code to get access.')">
                            <Link class="mx-btn mx-btn-small" :href="urls.join">{{ t('Enter invitation code') }}</Link>
                            <Link v-if="noServerHelp" class="mx-btn mx-btn-small" :href="noServerHelp">{{ t('Contact the club') }}</Link>
                        </MxEmpty>
                    </MxSection>
                </div>
            </aside>
            <section v-if="requestQuota || (showStatistics && stats !== null && hasActive) || maintenance.length || !announcements.length" class="home-activity">
                <h2>{{ t('Your activity') }}</h2>

                <section v-if="requestQuota" class="mx-card home-card" aria-labelledby="home-requests">
                    <div class="mx-section-head">
                        <h3 id="home-requests">{{ t('Requests') }}</h3>
                        <Link class="mx-btn mx-btn-small" :href="urls.requests">{{ t('All requests') }}</Link>
                    </div>
                    <QuotaSummary v-if="requestQuota.canSubmit" :remaining="requestQuota.remaining" :limit="requestQuota.limit" :resets-at="requestQuota.resetsAt" />
                    <p v-else class="mx-muted">{{ t('Activate server access to send a request.') }}</p>
                    <Deferred data="recentRequests">
                        <template #fallback><MxSkeleton :lines="3" />
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                        <ul v-if="recentRequests?.length" class="home-requests">
                            <HomeRequest v-for="entry in recentRequests" :key="entry.key" :entry="entry" :requests-url="urls.requests" />
                        </ul>
                        <p v-else class="mx-muted mx-small">{{ t('You have not requested anything yet.') }}</p>
                    </Deferred>
                    <Link v-if="requestQuota.canSubmit && requestQuota.remaining !== 0" class="mx-btn mx-btn-primary" :href="urls.requests">{{ t('Request a title') }}</Link>
                </section>

                <section v-if="showStatistics && stats !== null && hasActive" class="mx-card home-card" aria-labelledby="home-stats">
                    <div class="mx-section-head">
                        <h3 id="home-stats">{{ t('Your month') }}</h3>
                        <Link class="mx-btn mx-btn-small" :href="urls.stats">{{ t('Statistics') }}</Link>
                    </div>
                    <Deferred data="stats">
                        <template #fallback><MxSkeleton :lines="2" />
    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>

                        <HomeWatchStats v-if="stats" :stats="stats" />
                        <p v-else class="mx-muted mx-small">{{ t('Your watch time shows here once the club shares it.') }}</p>
                    </Deferred>
                </section>

                <section v-if="maintenance.length" class="mx-card home-card" aria-labelledby="home-maintenance">
                    <h3 id="home-maintenance" class="home-icon-title"><component :is="memberHomeIcons.maintenance" aria-hidden="true" />{{ t('Planned maintenance') }}</h3>
                    <ul class="mx-list">
                        <li v-for="entry in maintenance" :key="entry.id">
                            <div class="mx-list-main"><strong class="home-maintenance-description">{{ entry.description }}</strong><span v-if="entry.note" class="mx-muted mx-small">{{ entry.note }}</span></div>
                        </li>
                    </ul>
                </section>

                <section v-if="!announcements.length && !maintenance.length" class="mx-card mx-card-flat home-card" aria-labelledby="home-news">
                    <h3 id="home-news" class="home-icon-title"><component :is="memberHomeIcons.news" aria-hidden="true" />{{ t('News from the club') }}</h3>
                    <p class="mx-muted mx-small">{{ t('Nothing new from the club right now.') }}</p>
                </section>
            </section>
        </div>
    </AppShell>

    <ContextualMedia :open="mediaOpen" :item="mediaItem" @close="closeMedia" />
</template>


<style scoped src="../../theme/pages/MemberHome.css"></style>
