<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, open: Array, decided: Array, storeUrl: String });
const page = usePage();
const editor = ref(null);
const form = useForm({ title: '', note: '' });
const vote = useForm({ on: false });

function submit() {
    form.post(props.storeUrl, { onSuccess: () => { form.reset(); editor.value.close(); } });
}
function toggle(entry) {
    vote.on = !entry.voted;
    vote.post(entry.voteUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Wishes" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Wishes</h1>
            <button type="button" class="button primary" @click="editor.showModal()"><Plus :size="18" /> Wish for a title</button>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <h2>Open wishes</h2>
            <ul v-if="open.length" class="lines">
                <li v-for="entry in open" :key="entry.id">
                    <div><strong>{{ entry.title }}</strong><span v-if="entry.note">{{ entry.note }}</span></div>
                    <span class="pill" :class="{ good: entry.voted }">{{ entry.votes }} {{ entry.votes === 1 ? 'vote' : 'votes' }}</span>
                    <button class="button secondary" type="button" :aria-pressed="entry.voted" :disabled="vote.processing" @click="toggle(entry)">
                        {{ entry.voted ? 'Remove vote' : 'Vote' }}
                    </button>
                </li>
            </ul>
            <p v-else class="muted">No wishes yet.</p>
        </section>
        <section v-if="decided.length" class="surface section">
            <h2>Recently decided</h2>
            <ul class="lines">
                <li v-for="entry in decided" :key="entry.id">
                    <div><strong>{{ entry.title }}</strong><span v-if="entry.answer">{{ entry.answer }}</span></div>
                    <span class="pill" :class="{ good: entry.added }">{{ entry.status }}</span>
                </li>
            </ul>
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="wish-heading">
            <form @submit.prevent="submit">
                <h2 id="wish-heading">Wish for a title</h2>
                <label>Film or series<input v-model.trim="form.title" maxlength="150" required></label>
                <label>Note (optional)<textarea v-model.trim="form.note" maxlength="500" rows="2"></textarea></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="editor.close()">Cancel</button>
                    <button class="button primary" :disabled="form.processing">Send wish</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>
