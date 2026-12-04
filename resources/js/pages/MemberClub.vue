<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Clapperboard, Film, Megaphone, MessageSquare, Star, Users, Wrench } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import { focusFragment } from '../support/focusFragment.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, entries: Array, canWrite: Boolean,
    postsEnabled: Boolean, adminLinks: Array, emojis: Array, storeUrl: String, posters: Array });
const page = usePage();
const editor = ref(null);
const confirmation = ref(null);
const selected = ref(null);
const pending = ref(null);
const form = useForm({ body: '' });
const action = useForm({});
const interaction = useForm({});
const activityIcons = { post: MessageSquare, wish_new: Star, wish_added: Star, message: Megaphone, new_titles: Film, new_members: Users, maintenance: Wrench };
onMounted(() => focusFragment(/^club-library$/));

function write(post = null) {
    selected.value = post;
    form.resetAndClearErrors();
    editor.value.showModal();
}
function submit() {
    form.post(selected.value?.commentUrl ?? props.storeUrl, { preserveScroll: true, onSuccess: () => editor.value.close() });
}
function confirm(entry, kind) {
    pending.value = { url: kind === 'delete' ? entry.deleteUrl : entry.reportUrl, kind };
    confirmation.value.showModal();
}
function runAction() {
    action.submit(pending.value.kind === 'delete' ? 'delete' : 'post', pending.value.url, {
        preserveScroll: true, onSuccess: () => confirmation.value.close(),
    });
}
function interact(url, data) {
    router.post(url, data, { preserveScroll: true, onStart: () => { interaction.processing = true; }, onFinish: () => { interaction.processing = false; } });
}
</script>

<template>
    <AppShell title="Club" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><h1>Club</h1><p class="muted">Talk with other members and follow announcements, movie nights and wishes.</p></div>
            <div class="row-actions">
                <Link v-if="urls.wishes" class="button secondary" :href="urls.wishes">Browse wishes</Link>
                <button v-if="canWrite" type="button" class="button primary" @click="write()">Write a post</button>
            </div>
        </header>
        <section v-if="!canWrite || adminLinks.length" class="club-tools">
            <details v-if="adminLinks.length">
                <summary>Manage the club</summary>
                <div class="row-actions">
                    <Link v-for="item in adminLinks" :key="item.url" class="button secondary" :href="item.url">{{ item.name }}</Link>
                </div>
            </details>
            <p v-if="!canWrite" class="muted">{{ postsEnabled ? 'An active membership is required to post or comment.' : 'Posts and comments are disabled in Club settings.' }}</p>
        </section>
        <section v-if="posters.length" id="club-library" class="surface section" aria-labelledby="club-library-heading" tabindex="-1">
            <h2 id="club-library-heading">New on your servers</h2>
            <div class="club-posters">
                <Link v-for="item in posters" :key="item.key" :href="item.find" class="club-poster">
                    <span class="poster-image">
                        <Clapperboard :size="22" aria-hidden="true" />
                        <img :src="item.image" alt="" loading="lazy" @error="$event.target.hidden = true">
                    </span>
                    <strong>{{ item.title }}</strong>
                    <small class="muted">{{ item.server }}<template v-if="item.year"> · {{ item.year }}</template></small>
                </Link>
            </div>
        </section>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <p v-if="!entries.length" class="surface section muted">{{ canWrite ? 'Start the conversation with a post.' : 'No club activity yet.' }}</p>
        <section v-if="entries.length" class="club-feed" aria-labelledby="club-feed-heading">
            <h2 id="club-feed-heading">Club activity</h2>
        <article v-for="entry in entries" :id="entry.anchor" :key="entry.key" class="surface section club-entry">
            <div class="club-entry-heading">
                <img v-if="entry.poster" class="entry-poster" :src="entry.poster" alt="" loading="lazy" @error="$event.target.hidden = true">
                <span v-else class="entry-icon"><component :is="activityIcons[entry.kind] ?? MessageSquare" :size="20" aria-hidden="true" /></span>
                <div>
                    <strong v-if="entry.kind === 'post'">{{ entry.author }}</strong>
                    <a v-else-if="entry.url" :href="entry.url" class="text-link">{{ entry.title }}</a>
                    <strong v-else>{{ entry.title }}</strong>
                    <span v-if="entry.admin" class="pill">Admin</span>
                </div>
                    <span v-if="entry.date" class="muted entry-date">{{ entry.date }}</span>
            </div>
            <p v-if="entry.body">{{ entry.body }}</p>
            <div v-if="entry.reactionUrl" class="club-actions inline">
                <button v-for="emoji in emojis" :key="emoji" type="button" class="button secondary" :disabled="interaction.processing"
                    :aria-pressed="entry.reactions[emoji]?.mine ?? false" :aria-label="`React with ${emoji}`"
                    @click="interact(entry.reactionUrl, { emoji })">{{ emoji }} {{ entry.reactions[emoji]?.count || '' }}</button>
            </div>
            <button v-if="entry.voteUrl" type="button" class="button secondary" :aria-pressed="entry.voted" :disabled="interaction.processing"
                @click="interact(entry.voteUrl, { on: !entry.voted })">{{ entry.voted ? 'Remove vote' : 'Vote' }}</button>
            <ul v-if="entry.comments?.length" class="lines club-comments">
                <li v-for="comment in entry.comments" :key="comment.id">
                    <div><strong>{{ comment.author }}</strong><span>{{ comment.date }}</span><p>{{ comment.body }}</p></div>
                    <button v-if="comment.deleteUrl" type="button" class="button secondary" @click="confirm(comment, 'delete')">Delete</button>
                    <button v-if="comment.reportUrl" type="button" class="button secondary" @click="confirm(comment, 'report')">Report</button>
                </li>
            </ul>
            <div v-if="entry.kind === 'post'" class="club-actions inline">
                <button v-if="canWrite" type="button" class="button secondary" @click="write(entry)">Comment</button>
                <button v-if="entry.deleteUrl" type="button" class="button secondary" @click="confirm(entry, 'delete')">Delete</button>
                <button v-if="entry.reportUrl" type="button" class="button secondary" @click="confirm(entry, 'report')">Report</button>
            </div>
        </article>
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="club-editor-title">
            <form @submit.prevent="submit">
                <h2 id="club-editor-title">{{ selected ? 'Write a comment' : 'Write a post' }}</h2>
                <label>Message<textarea v-model.trim="form.body" rows="4" :maxlength="selected ? 500 : 1000" required></textarea></label>
                <p v-if="form.errors.body" class="request-error" role="alert">{{ form.errors.body }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="editor.close()">Cancel</button>
                    <button class="button primary" :disabled="form.processing">Post</button>
                </div>
            </form>
        </dialog>
        <dialog ref="confirmation" class="surface editor" aria-labelledby="club-confirm-title">
            <form v-if="pending" @submit.prevent="runAction">
                <h2 id="club-confirm-title">{{ pending.kind === 'delete' ? 'Delete this message?' : 'Report this message?' }}</h2>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="confirmation.close()">Cancel</button>
                    <button class="button primary" :disabled="action.processing">{{ pending.kind === 'delete' ? 'Delete' : 'Report' }}</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.club-tools details { display: grid; border-top: 1px solid var(--line); padding-block: .65rem; }
.club-tools summary { width: fit-content; cursor: pointer; color: var(--quiet); font-weight: 650; }
.club-tools .row-actions { justify-content: flex-start; margin-top: .75rem; }
.club-posters { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 8.5rem), 1fr)); gap: .85rem; }
.club-poster { display: grid; align-content: start; gap: .25rem; min-width: 0; overflow-wrap: anywhere; }
.club-poster:hover strong { color: var(--accent); }
.poster-image { position: relative; display: grid; place-items: center; aspect-ratio: 2 / 3; overflow: hidden; border-radius: .55rem; background: var(--base); color: var(--quiet); }
.poster-image img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.club-feed { display: grid; gap: .75rem; }
.club-entry { display: grid; gap: .75rem; }
.club-entry-heading { display: flex; flex-wrap: wrap; align-items: center; gap: .55rem .85rem; overflow-wrap: anywhere; }
.entry-poster { width: 3.25rem; aspect-ratio: 2 / 3; object-fit: cover; border-radius: .4rem; }
.entry-icon { display: grid; place-items: center; width: 2.5rem; height: 2.5rem; border-radius: .6rem; color: var(--accent); background: color-mix(in srgb, var(--accent) 12%, var(--panel)); }
.entry-date { margin-inline-start: auto; }
</style>
