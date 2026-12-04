<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, enabled: Boolean, posters: Boolean,
    blocks: Array, pictures: Array, saveUrl: String, publicUrl: String, siteOpensAt: String, applicationsOpenAt: String });
const page = usePage();
const options = {
    hero: 'Hero', text: 'Text', image: 'Picture', posters: 'Posters', status: 'Server status',
    faq: 'Questions and answers', buttons: 'Buttons', join: 'Sign-in and join buttons', pages: 'Links to pages',
};
const defaults = {
    hero: { logo: true, buttons: true, height: 'normal', background: 'none' },
    posters: { count: 12 }, faq: { items: [] }, buttons: { items: [] },
};
let nextId = 0;
const block = (type, data = {}) => ({ id: ++nextId, type, data: { ...(defaults[type] ?? {}), ...JSON.parse(JSON.stringify(data)) } });
function localDate(value) {
    if (!value) return '';
    const date = new Date(value);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}
const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const form = useForm({ landing_enabled: props.enabled, landing_posters: props.posters,
    landing_opens_at: localDate(props.siteOpensAt), apply_opens_at: localDate(props.applicationsOpenAt),
    landing_blocks: props.blocks.map(entry => block(entry.type, entry.data)) });
const kind = ref('hero');

function move(items, index, direction) {
    const target = index + direction;
    if (target < 0 || target >= items.length) return;
    [items[index], items[target]] = [items[target], items[index]];
}

function addItem(entry) {
    entry.data.items.push(entry.type === 'faq' ? { question: '', answer: '' } : { label: '', url: '', style: 'secondary' });
}

function save() {
    const timestamp = value => value ? new Date(value).toISOString().replace(/\.\d{3}Z$/, '+00:00') : null;
    form.transform(data => ({ ...data, landing_blocks: data.landing_blocks.map(({ type, data }) => ({ type, data })),
        landing_opens_at: timestamp(data.landing_opens_at), apply_opens_at: timestamp(data.apply_opens_at) }))
        .post(props.saveUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Front page" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Front page</h1><a v-if="enabled || siteOpensAt || applicationsOpenAt" class="button secondary" :href="publicUrl" target="_blank" rel="noopener">Open public address</a></header>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <form class="settings-form front-editor" @submit.prevent="save">
            <section class="surface section settings-form front-visibility">
                <h2>Visibility</h2>
                <label class="checkbox-label"><input v-model="form.landing_enabled" type="checkbox"> Show a front page to visitors</label>
                <label class="checkbox-label"><input v-model="form.landing_posters" type="checkbox"> Allow public posters from media servers</label>
            </section>
            <section class="surface section settings-form front-schedule">
                <h2>Opening countdowns</h2>
                <div class="form-grid">
                    <label>Site opens<input v-model="form.landing_opens_at" type="datetime-local"></label>
                    <label>Applications open<input v-model="form.apply_opens_at" type="datetime-local"></label>
                </div>
                <p class="muted">Times use your browser’s time zone ({{ timezone }}). Leave a date blank to skip that countdown. Applications must be enabled under Settings → Invitations.</p>
                <p v-if="form.errors.landing_opens_at || form.errors.apply_opens_at" class="errors">{{ form.errors.landing_opens_at ?? form.errors.apply_opens_at }}</p>
            </section>
            <section class="surface section settings-form">
                <h2>Page blocks</h2>
                <p v-if="!form.landing_blocks.length" class="muted">No blocks yet.</p>
                <fieldset v-for="(entry, index) in form.landing_blocks" :key="entry.id" class="server-option settings-form">
                    <legend>{{ options[entry.type] }}</legend>
                    <div class="row-actions">
                        <button type="button" class="button secondary" :disabled="index === 0" @click="move(form.landing_blocks, index, -1)">Move up</button>
                        <button type="button" class="button secondary" :disabled="index + 1 === form.landing_blocks.length" @click="move(form.landing_blocks, index, 1)">Move down</button>
                        <button type="button" class="button secondary" @click="form.landing_blocks.splice(index, 1)">Remove block</button>
                    </div>
                    <template v-if="entry.type === 'hero'">
                        <label>Title<input v-model="entry.data.title" maxlength="120"></label>
                        <label>Text<textarea v-model="entry.data.text" rows="3" maxlength="2000"></textarea></label>
                        <div class="form-grid">
                            <label>Height<select v-model="entry.data.height"><option value="normal">Fit the text</option><option value="tall">Tall</option><option value="full">Full screen</option></select></label>
                            <label>Background<select v-model="entry.data.background"><option value="none">None</option><option value="site">Sign-in background</option><option value="image">Picture</option><option value="posters">Server posters</option><option value="gradient">Two colours</option></select></label>
                        </div>
                        <label class="checkbox-label"><input v-model="entry.data.logo" type="checkbox"> Show logo</label>
                        <label class="checkbox-label"><input v-model="entry.data.buttons" type="checkbox"> Show sign-in and join buttons</label>
                        <div v-if="entry.data.background === 'gradient'" class="form-grid">
                            <label>From colour<input v-model="entry.data.from" type="text" placeholder="#112233" maxlength="7" pattern="#[0-9a-fA-F]{6}"></label>
                            <label>To colour<input v-model="entry.data.to" type="text" placeholder="#445566" maxlength="7" pattern="#[0-9a-fA-F]{6}"></label>
                        </div>
                    </template>
                    <label v-if="entry.type === 'image' || (entry.type === 'hero' && entry.data.background === 'image')">Picture
                        <select v-model="entry.data.image" :required="entry.type === 'image'" aria-label="Picture">
                            <option value="">Choose a picture</option>
                            <option v-if="entry.data.image && !pictures.some(image => image.key === entry.data.image)" :value="entry.data.image">Missing picture</option>
                            <option v-for="image in pictures" :key="image.key" :value="image.key">{{ image.name }}</option>
                        </select>
                    </label>
                    <template v-if="entry.type === 'image'">
                        <label>Caption<input v-model="entry.data.caption" maxlength="200"></label>
                        <label>Link (optional)<input v-model="entry.data.link" maxlength="300" placeholder="/p/about"></label>
                        <label class="checkbox-label"><input v-model="entry.data.wide" type="checkbox"> Wide picture</label>
                    </template>
                    <label v-if="['text', 'posters', 'status', 'faq', 'pages'].includes(entry.type)">Heading<input v-model="entry.data.heading" maxlength="120"></label>
                    <label v-if="entry.type === 'text'">Text (Markdown)<textarea v-model="entry.data.body" rows="6" maxlength="10000"></textarea></label>
                    <label v-if="entry.type === 'posters'">Posters to show<select v-model="entry.data.count"><option v-for="count in [6,12,18,24]" :key="count" :value="count">{{ count }}</option></select></label>
                    <template v-if="['faq', 'buttons'].includes(entry.type)">
                        <fieldset v-for="(item, position) in entry.data.items" :key="position" class="server-option settings-form">
                            <legend>{{ entry.type === 'faq' ? 'Question' : 'Button' }} {{ position + 1 }}</legend>
                            <template v-if="entry.type === 'faq'">
                                <label>Question<input v-model="item.question" maxlength="200" required></label>
                                <label>Answer (Markdown)<textarea v-model="item.answer" maxlength="3000" rows="3"></textarea></label>
                            </template>
                            <template v-else>
                                <label>Label<input v-model="item.label" maxlength="60" required></label>
                                <label>Link<input v-model="item.url" maxlength="300" placeholder="/p/rules" required></label>
                                <label>Style<select v-model="item.style"><option value="primary">Accent</option><option value="secondary">Secondary</option></select></label>
                            </template>
                            <div class="row-actions">
                                <button type="button" class="button secondary" :disabled="position === 0" @click="move(entry.data.items, position, -1)">Move up</button>
                                <button type="button" class="button secondary" :disabled="position + 1 === entry.data.items.length" @click="move(entry.data.items, position, 1)">Move down</button>
                                <button type="button" class="button secondary" @click="entry.data.items.splice(position, 1)">Remove item</button>
                            </div>
                        </fieldset>
                        <button type="button" class="button secondary" :disabled="entry.data.items.length >= (entry.type === 'faq' ? 30 : 6)" @click="addItem(entry)">{{ entry.type === 'faq' ? 'Add question' : 'Add button' }}</button>
                    </template>
                    <ul v-if="Object.keys(form.errors).some(key => key.startsWith('landing_blocks.' + index + '.'))" class="errors" role="alert">
                        <li v-for="(error, key) in form.errors" v-show="key.startsWith('landing_blocks.' + index + '.')" :key="key">{{ error }}</li>
                    </ul>
                </fieldset>
                <label>Block type<select v-model="kind" aria-label="Block type"><option v-for="(label, value) in options" :key="value" :value="value">{{ label }}</option></select></label>
                <button type="button" class="button secondary" :disabled="form.landing_blocks.length >= 30" @click="form.landing_blocks.push(block(kind))">Add block</button>
            </section>
            <p v-if="form.errors.landing_blocks" class="errors" role="alert">{{ form.errors.landing_blocks }}</p>
            <button type="submit" class="button primary" :disabled="form.processing">Save front page</button>
        </form>
    </AppShell>
</template>

<style scoped>
.front-editor { max-width: none; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); align-items: start; gap: 1rem; }
.front-editor > .settings-form, .front-editor > .section > .settings-form { max-width: none; }
.front-editor > :not(.front-visibility, .front-schedule) { grid-column: 1 / -1; }
@media (max-width: 62rem) {
    .front-editor { grid-template-columns: minmax(0, 1fr); }
}
</style>
