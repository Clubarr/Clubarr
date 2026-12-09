<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Film, Megaphone, MessageSquare, PenLine, Star, Users, Wrench } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import CommunityTabs from '../components/member/CommunityTabs.vue';
import CommunityEvents from '../components/member/CommunityEvents.vue';
import { communityEntries } from '../support/communityV2.js';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxPoster from '../components/member/MxPoster.vue';
import MxSection from '../components/member/MxSection.vue';
import TitleRail from '../components/member/TitleRail.vue';
import { focusFragment } from '../support/focusFragment.js';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, entries: Array, canWrite: Boolean,
    postsEnabled: Boolean, adminLinks: Array, emojis: Array, storeUrl: String, posters: Array, communityTab: { type: String, default: 'activity' }, communityEvents: Object });
const visibleEntries = computed(() => communityEntries(props.entries, props.communityTab));
const page = usePage();
const writing = ref(false);
const confirming = ref(false);
const selected = ref(null);
const pending = ref(null);
const form = useForm({ body: '' });
const action = useForm({});
const interaction = useForm({});
const activityIcons = { post: MessageSquare, wish_new: Star, wish_added: Star, message: Megaphone, new_titles: Film, new_members: Users, maintenance: Wrench };
const fresh = computed(() => props.posters.map(item => ({ key: item.key, title: item.title, poster: item.image, href: item.find, detail: [item.server, item.year].filter(Boolean).join(' · ') })));
onMounted(() => focusFragment(/^club-library$/));

function write(post = null) {
    selected.value = post;
    form.resetAndClearErrors();
    writing.value = true;
}
function submit() {
    form.post(selected.value?.commentUrl ?? props.storeUrl, { preserveScroll: true, onSuccess: () => { writing.value = false; } });
}
function confirm(entry, kind) {
    pending.value = { url: kind === 'delete' ? entry.deleteUrl : entry.reportUrl, kind };
    confirming.value = true;
}
function runAction() {
    action.submit(pending.value.kind === 'delete' ? 'delete' : 'post', pending.value.url, {
        preserveScroll: true, onSuccess: () => { confirming.value = false; },
    });
}
function interact(url, data) {
    if (interaction.processing) return;
    router.post(url, { ...data, community_tab: props.communityTab }, { preserveScroll: true, onStart: () => { interaction.processing = true; }, onFinish: () => { interaction.processing = false; } });
}
</script>

<template>
    <AppShell :title="t('Community')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('Community') }}</h1>
                <p>{{ t('Talk with other members and follow announcements, movie nights and wishes.') }}</p>
            </div>
            <div class="mx-head-actions">
                <button v-if="canWrite && communityTab === 'activity'" type="button" class="mx-btn mx-btn-primary" @click="write()"><PenLine :size="18" aria-hidden="true" />{{ t('Write a post') }}</button>
            </div>
        </header>

        <CommunityTabs :urls="urls" :portal="site?.portal" :active="communityTab" />
        <MxNotice v-if="page.flash.notice" tone="ok" :title="page.flash.notice" role="status" />

        <CommunityEvents v-if="communityTab === 'events' && communityEvents" :data="communityEvents" />
        <MxSection v-if="communityTab === 'activity' && posters.length" id="club-library" :title="t('New on your servers')" tabindex="-1">
            <TitleRail :items="fresh" :label="t('New on your servers')" />
        </MxSection>

        <div v-if="communityTab !== 'events'" class="mx-split">
            <MxSection :title="communityTab === 'news' ? t('News from the club') : t('Club activity')">
                <MxEmpty v-if="!visibleEntries.length" :icon="MessageSquare" :title="communityTab === 'news' ? t('No news yet.') : canWrite ? t('Start the conversation with a post.') : t('No club activity yet.')"
                    :body="communityTab === 'activity' ? t('Posts, announcements and movie nights show up here.') : undefined">
                    <button v-if="canWrite && communityTab === 'activity'" type="button" class="mx-btn mx-btn-primary" @click="write()">{{ t('Write a post') }}</button>
                </MxEmpty>
                <div v-else class="club-feed">
                    <article v-for="entry in visibleEntries" :id="entry.anchor" :key="entry.key" class="mx-card club-entry">
                        <div class="club-head">
                            <div v-if="entry.poster" class="club-poster"><MxPoster :src="entry.poster" :title="entry.title ?? entry.author ?? ''" :width="52" /></div>
                            <span v-else class="club-icon"><component :is="activityIcons[entry.kind] ?? MessageSquare" :size="20" aria-hidden="true" /></span>
                            <div class="club-who">
                                <strong v-if="entry.kind === 'post'">{{ entry.author }}</strong>
                                <a v-else-if="entry.url" :href="entry.url" class="mx-link">{{ entry.title }}</a>
                                <strong v-else>{{ entry.title }}</strong>
                                <span v-if="entry.admin" class="mx-status is-info">{{ t('Admin') }}</span>
                            </div>
                            <span v-if="entry.date" class="mx-muted mx-small club-date">{{ entry.date }}</span>
                        </div>
                        <p v-if="entry.body" class="club-body">{{ entry.body }}</p>
                        <div v-if="entry.reactionUrl" class="club-row">
                            <button v-for="emoji in emojis" :key="emoji" type="button" class="mx-btn club-react" :disabled="interaction.processing"
                                :aria-pressed="entry.reactions[emoji]?.mine ?? false" :aria-label="t('React with :emoji', { emoji })"
                                @click="interact(entry.reactionUrl, { emoji })">{{ emoji }} {{ entry.reactions[emoji]?.count || '' }}</button>
                        </div>
                        <div v-if="entry.voteUrl" class="club-row">
                            <button type="button" class="mx-btn" :class="{ 'mx-btn-primary': entry.voted }" :aria-pressed="entry.voted" :disabled="interaction.processing"
                                @click="interact(entry.voteUrl, { on: !entry.voted })">{{ entry.voted ? t('Remove vote') : t('Vote') }}</button>
                        </div>
                        <ul v-if="entry.comments?.length" class="mx-list club-comments">
                            <li v-for="comment in entry.comments" :key="comment.id">
                                <div class="mx-list-main"><span><strong>{{ comment.author }}</strong> <span class="mx-muted mx-small">{{ comment.date }}</span></span><p class="club-body">{{ comment.body }}</p></div>
                                <button v-if="comment.deleteUrl" type="button" class="mx-btn mx-btn-small mx-btn-quiet" @click="confirm(comment, 'delete')">{{ t('Delete') }}</button>
                                <button v-if="comment.reportUrl" type="button" class="mx-btn mx-btn-small mx-btn-quiet" @click="confirm(comment, 'report')">{{ t('Report') }}</button>
                            </li>
                        </ul>
                        <div v-if="entry.kind === 'post'" class="club-row">
                            <button v-if="canWrite" type="button" class="mx-btn mx-btn-small" @click="write(entry)">{{ t('Comment') }}</button>
                            <button v-if="entry.deleteUrl" type="button" class="mx-btn mx-btn-small mx-btn-quiet" @click="confirm(entry, 'delete')">{{ t('Delete') }}</button>
                            <button v-if="entry.reportUrl" type="button" class="mx-btn mx-btn-small mx-btn-quiet" @click="confirm(entry, 'report')">{{ t('Report') }}</button>
                        </div>
                    </article>
                </div>
            </MxSection>

            <aside class="club-side" :aria-label="t('About the club')">
                <section v-if="communityTab === 'activity'" class="mx-card mx-card-flat">
                    <h2>{{ t('Say something') }}</h2>
                    <p v-if="canWrite" class="mx-muted mx-small">{{ t('Share a thought or ask the others what to watch next.') }}</p>
                    <p v-else class="mx-muted mx-small">{{ postsEnabled ? t('An active membership is required to post or comment.') : t('Posts and comments are disabled in Club settings.') }}</p>
                    <button v-if="canWrite" type="button" class="mx-btn mx-btn-primary" @click="write()">{{ t('Write a post') }}</button>
                </section>
                <section v-if="adminLinks.length" class="mx-card mx-card-flat">
                    <h2>{{ t('Manage the club') }}</h2>
                    <div class="club-row"><Link v-for="item in adminLinks" :key="item.url" class="mx-btn mx-btn-small" :href="item.url">{{ item.name }}</Link></div>
                </section>
            </aside>
        </div>

        <MxDialog :open="writing" :title="selected ? t('Write a comment') : t('Write a post')" @close="writing = false">
            <form id="club-form" class="mx-form" @submit.prevent="submit">
                <label class="mx-field"><span>{{ t('Message') }}</span><textarea v-model.trim="form.body" rows="4" :maxlength="selected ? 500 : 1000" required :aria-invalid="form.errors.body ? 'true' : undefined"></textarea></label>
                <p v-if="form.errors.body" class="mx-error" role="alert">{{ form.errors.body }}</p>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="writing = false">{{ t('Cancel') }}</button>
                <button class="mx-btn mx-btn-primary" type="submit" form="club-form" :disabled="form.processing">{{ t('Post') }}</button>
            </template>
        </MxDialog>
        <MxDialog :open="confirming" :title="pending?.kind === 'delete' ? t('Delete this message?') : t('Report this message?')" @close="confirming = false">
            <form v-if="pending" id="club-confirm" @submit.prevent="runAction"></form>
            <template #actions>
                <button type="button" class="mx-btn" @click="confirming = false">{{ t('Cancel') }}</button>
                <button class="mx-btn" :class="pending?.kind === 'delete' ? 'mx-btn-danger' : 'mx-btn-primary'" type="submit" form="club-confirm" :disabled="action.processing">{{ pending?.kind === 'delete' ? t('Delete') : t('Report') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped>
.club-feed { display: grid; gap: 1rem; }
.club-entry { display: grid; gap: .85rem; }
.club-head { display: flex; align-items: center; gap: .85rem; min-width: 0; }
.club-poster { flex: none; width: 3.25rem; }
.club-icon { display: grid; flex: none; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: 12px; background: var(--mx-accent-soft); color: var(--mx-accent-text); }
.club-who { display: flex; flex: 1; flex-wrap: wrap; align-items: center; gap: .2rem .6rem; min-width: 0; overflow-wrap: anywhere; }
.club-date { flex: none; }
.club-body { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
.club-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.club-react { min-width: 3.25rem; padding: 0 .8rem; }
.club-react[aria-pressed="true"] { border-color: var(--mx-accent); background: var(--mx-accent-soft); }
.club-comments { padding-left: 1rem; border-left: 2px solid var(--mx-line); }
.club-comments > li { align-items: flex-start; flex-wrap: wrap; }
.club-comments .mx-btn-small { min-height: 2.75rem; }
.club-entry .mx-btn-small { min-height: 2.75rem; }
.club-side { display: grid; gap: 1rem; align-content: start; }
.club-side .mx-card { display: grid; gap: .75rem; justify-items: start; }
@media (min-width: 1021px) { .club-side { position: sticky; top: calc(var(--mx-bar) + 1rem); } }
</style>
