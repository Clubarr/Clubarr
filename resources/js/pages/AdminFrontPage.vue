<script setup>
import { landingHeroAppearance, landingButtonAppearance, landingButtonStyle, setLandingButtonStyle } from '../../theme/landing-editor.js';
import { adminNoteRows, announcementRows } from '../../theme/geometry.js';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import SettingsActions from '../components/admin/SettingsActions.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, enabled: Boolean, posters: Boolean,
    blocks: Array, pictures: Array, saveUrl: String, publicUrl: String, siteOpensAt: String, applicationsOpenAt: String });
const options = {
    hero: 'Hero', text: 'Text', image: 'Picture', posters: 'Posters', status: 'Server status',
    faq: 'Questions and answers', buttons: 'Buttons', join: 'Sign-in and join buttons', pages: 'Links to pages',
};
const defaults = {
    hero: { logo: true, buttons: true, ...landingHeroAppearance },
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
    entry.data.items.push(entry.type === 'faq' ? { question: '', answer: '' } : { label: '', url: '', ...landingButtonAppearance });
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
        <PageHeader eyebrow="Website" title="Front page" description="Set visibility, opening dates and the public page blocks."><a v-if="enabled || siteOpensAt || applicationsOpenAt" class="cx-btn" :href="publicUrl" target="_blank" rel="noopener">Open public address</a></PageHeader>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <Notice />
        <form class="cx-settings-layout front-editor" @submit.prevent="save">
            <Panel title="Visibility" class="front-visibility">
                <div class="cx-settings-fields">
                    <label class="cx-check"><input v-model="form.landing_enabled" type="checkbox"> Show a front page to visitors</label>
                    <label class="cx-check"><input v-model="form.landing_posters" type="checkbox"> Allow public posters from media servers</label>
                </div>
            </Panel>
            <Panel title="Opening countdowns" class="front-schedule">
                <div class="cx-settings-fields">
                    <div class="cx-form-grid">
                        <label class="cx-field">Site opens<input v-model="form.landing_opens_at" type="datetime-local"></label>
                        <label class="cx-field">Applications open<input v-model="form.apply_opens_at" type="datetime-local"></label>
                    </div>
                    <p class="cx-hint">Times use your browser’s time zone ({{ timezone }}). Leave a date blank to skip that countdown. Applications must be enabled under Settings → Invitations.</p>
                    <p v-if="form.errors.landing_opens_at || form.errors.apply_opens_at" class="cx-error">{{ form.errors.landing_opens_at ?? form.errors.apply_opens_at }}</p>
                </div>
            </Panel>
            <Panel title="Page blocks" class="cx-settings-wide">
                <div class="cx-settings-fields">
                    <EmptyState v-if="!form.landing_blocks.length" title="No blocks yet" text="Choose a block type below to build your front page." />
                    <fieldset v-for="(entry, index) in form.landing_blocks" :key="entry.id" class="cx-settings-fields">
                        <legend>{{ options[entry.type] }}</legend>
                        <div class="cx-actions">
                            <button type="button" class="cx-btn" :disabled="index === 0" @click="move(form.landing_blocks, index, -1)">Move up</button>
                            <button type="button" class="cx-btn" :disabled="index + 1 === form.landing_blocks.length" @click="move(form.landing_blocks, index, 1)">Move down</button>
                            <button type="button" class="cx-btn" @click="form.landing_blocks.splice(index, 1)">Remove block</button>
                        </div>
                        <template v-if="entry.type === 'hero'">
                            <label class="cx-field">Title<input v-model="entry.data.title" maxlength="120"></label>
                            <label class="cx-field">Text<textarea v-model="entry.data.text" :rows="adminNoteRows" maxlength="2000"></textarea></label>
                            <div class="cx-form-grid">
                                <label class="cx-field">Height<select v-model="entry.data.height"><option value="normal">Fit the text</option><option value="tall">Tall</option><option value="full">Full screen</option></select></label>
                                <label class="cx-field">Background<select v-model="entry.data.background"><option value="none">None</option><option value="site">Sign-in background</option><option value="image">Picture</option><option value="posters">Server posters</option><option value="gradient">Two colours</option></select></label>
                            </div>
                            <label class="cx-check"><input v-model="entry.data.logo" type="checkbox"> Show logo</label>
                            <label class="cx-check"><input v-model="entry.data.buttons" type="checkbox"> Show sign-in and join buttons</label>
                            <div v-if="entry.data.background === 'gradient'" class="cx-form-grid">
                                <label class="cx-field">From colour<input v-model="entry.data.from" type="text" placeholder="#112233" maxlength="7" pattern="#[0-9a-fA-F]{6}"></label>
                                <label class="cx-field">To colour<input v-model="entry.data.to" type="text" placeholder="#445566" maxlength="7" pattern="#[0-9a-fA-F]{6}"></label>
                            </div>
                        </template>
                        <label class="cx-field" v-if="entry.type === 'image' || (entry.type === 'hero' && entry.data.background === 'image')">Picture
                            <select v-model="entry.data.image" :required="entry.type === 'image'" aria-label="Picture">
                                <option value="">Choose a picture</option>
                                <option v-if="entry.data.image && !pictures.some(image => image.key === entry.data.image)" :value="entry.data.image">Missing picture</option>
                                <option v-for="image in pictures" :key="image.key" :value="image.key">{{ image.name }}</option>
                            </select>
                        </label>
                        <template v-if="entry.type === 'image'">
                            <label class="cx-field">Caption<input v-model="entry.data.caption" maxlength="200"></label>
                            <label class="cx-field">Link (optional)<input v-model="entry.data.link" maxlength="300" placeholder="/p/about"></label>
                            <label class="cx-check"><input v-model="entry.data.wide" type="checkbox"> Wide picture</label>
                        </template>
                        <label class="cx-field" v-if="['text', 'posters', 'status', 'faq', 'pages'].includes(entry.type)">Heading<input v-model="entry.data.heading" maxlength="120"></label>
                        <label class="cx-field" v-if="entry.type === 'text'">Text (Markdown)<textarea v-model="entry.data.body" :rows="announcementRows" maxlength="10000"></textarea></label>
                        <label class="cx-field" v-if="entry.type === 'posters'">Posters to show<select v-model="entry.data.count"><option v-for="count in [6,12,18,24]" :key="count" :value="count">{{ count }}</option></select></label>
                        <template v-if="['faq', 'buttons'].includes(entry.type)">
                            <fieldset v-for="(item, position) in entry.data.items" :key="position" class="cx-settings-fields">
                                <legend>{{ entry.type === 'faq' ? 'Question' : 'Button' }} {{ position + 1 }}</legend>
                                <template v-if="entry.type === 'faq'">
                                    <label class="cx-field">Question<input v-model="item.question" maxlength="200" required></label>
                                    <label class="cx-field">Answer (Markdown)<textarea v-model="item.answer" maxlength="3000" :rows="adminNoteRows"></textarea></label>
                                </template>
                                <template v-else>
                                    <label class="cx-field">Label<input v-model="item.label" maxlength="60" required></label>
                                    <label class="cx-field">Link<input v-model="item.url" maxlength="300" placeholder="/p/rules" required></label>
                                    <label class="cx-field">Style<select :value="landingButtonStyle(item)" @change="setLandingButtonStyle(item, $event.target.value)"><option value="primary">Accent</option><option value="secondary">Secondary</option></select></label>
                                </template>
                                <div class="cx-actions">
                                    <button type="button" class="cx-btn" :disabled="position === 0" @click="move(entry.data.items, position, -1)">Move up</button>
                                    <button type="button" class="cx-btn" :disabled="position + 1 === entry.data.items.length" @click="move(entry.data.items, position, 1)">Move down</button>
                                    <button type="button" class="cx-btn" @click="entry.data.items.splice(position, 1)">Remove item</button>
                                </div>
                            </fieldset>
                            <button type="button" class="cx-btn" :disabled="entry.data.items.length >= (entry.type === 'faq' ? 30 : 6)" @click="addItem(entry)">{{ entry.type === 'faq' ? 'Add question' : 'Add button' }}</button>
                        </template>
                        <ul v-if="Object.keys(form.errors).some(key => key.startsWith('landing_blocks.' + index + '.'))" class="cx-error" role="alert">
                            <li v-for="(error, key) in form.errors" v-show="key.startsWith('landing_blocks.' + index + '.')" :key="key">{{ error }}</li>
                        </ul>
                    </fieldset>
                    <label class="cx-field">Block type<select v-model="kind" aria-label="Block type"><option v-for="(label, value) in options" :key="value" :value="value">{{ label }}</option></select></label>
                    <button type="button" class="cx-btn" :disabled="form.landing_blocks.length >= 30" @click="form.landing_blocks.push(block(kind))">Add block</button>
                </div>
            </Panel>
            <SettingsActions label="Save front page" :processing="form.processing" :errors="form.errors" />
        </form>
    </AppShell>
</template>


