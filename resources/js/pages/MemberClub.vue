<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, entries: Array, canWrite: Boolean,
    postsEnabled: Boolean, adminLinks: Array, emojis: Array, storeUrl: String });
const page = usePage();
const editor = ref(null);
const confirmation = ref(null);
const selected = ref(null);
const pending = ref(null);
const form = useForm({ body: '' });
const action = useForm({});
const interaction = useForm({});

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
        <section v-if="adminLinks.length || !canWrite" class="surface section">
            <h2 v-if="adminLinks.length">Manage the club</h2>
            <p v-if="!canWrite" class="muted">{{ postsEnabled ? 'An active membership is required to post or comment.' : 'Posts and comments are disabled in Club settings.' }}</p>
            <div v-if="adminLinks.length" class="row-actions">
                <Link v-for="item in adminLinks" :key="item.url" class="button secondary" :href="item.url">{{ item.name }}</Link>
            </div>
        </section>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <p v-if="!entries.length" class="surface section muted">{{ canWrite ? 'Start the conversation with a post.' : 'No club activity yet.' }}</p>
        <article v-for="entry in entries" :id="entry.anchor" :key="entry.key" class="surface section notice">
            <div class="section-heading">
                <div>
                    <strong v-if="entry.kind === 'post'">{{ entry.author }}</strong>
                    <a v-else-if="entry.url" :href="entry.url" class="text-link">{{ entry.title }}</a>
                    <strong v-else>{{ entry.title }}</strong>
                    <span v-if="entry.admin" class="pill">Admin</span>
                </div>
                <span v-if="entry.date" class="muted">{{ entry.date }}</span>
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
