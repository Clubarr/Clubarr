<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, settings: Object, themes: Object,
    fonts: Array, pictures: Array, logo: String, icon: String, saveUrl: String, assetUrls: Object });
const page = usePage();
const form = useForm({ ...props.settings });
const themeAccents = { foyer: '#e8b44c', streaming: '#e11d48', midnight: '#f43f5e', classic: '#7c3aed' };
const accent = computed(() => /^#[0-9a-f]{6}$/i.test(form.brand_color) ? form.brand_color : themeAccents[form.theme]);
const uploads = { logo: useForm({ file: null }), icon: useForm({ file: null }) };
const removal = useForm({});
watch(() => props.settings, value => {
    if (!form.isDirty) Object.assign(form, value);
});

function save() {
    form.post(props.saveUrl, { preserveScroll: true, onSuccess: () => window.location.reload() });
}

function upload(asset, event) {
    const input = event.currentTarget.elements.file;
    uploads[asset].file = input.files[0] ?? null;
    uploads[asset].post(props.assetUrls[asset], {
        forceFormData: true, preserveScroll: true,
        onSuccess: () => { input.value = ''; uploads[asset].reset(); },
    });
}

function remove(asset) {
    if (window.confirm('Remove the current ' + asset + '?')) removal.delete(props.assetUrls[asset], { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Appearance" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header"><h1>Appearance</h1></header>
        <AdminWebsiteNav :sections="sections" :current="current" />
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <form class="appearance-layout" @submit.prevent="save">
            <section class="surface section settings-form">
                <h2>Theme</h2>
                <div class="form-grid">
                    <label>Theme<select v-model="form.theme" aria-label="Theme" required><option v-for="(label, value) in themes" :key="value" :value="value">{{ label }}</option></select></label>
                    <label>Font<select v-model="form.font" aria-label="Font"><option value="">Theme default</option><option v-for="font in fonts" :key="font">{{ font }}</option></select></label>
                    <div class="accent-setting">
                        <label for="accent-code">Accent colour</label>
                        <div class="accent-input">
                            <input type="color" :value="accent" aria-label="Pick accent colour" @input="form.brand_color = $event.target.value">
                            <input id="accent-code" v-model.trim="form.brand_color" :placeholder="themeAccents[form.theme]" maxlength="7" pattern="#[0-9a-fA-F]{6}">
                        </div>
                        <button v-if="form.brand_color" class="button secondary" type="button" @click="form.brand_color = ''">Use theme colour</button>
                    </div>
                </div>
                <label class="checkbox-label"><input v-model="form.animations" type="checkbox"> Enable animations</label>
            </section>
            <section class="surface section settings-form">
                <h2>Public page background</h2>
                <label>Background<select v-model="form.bg_mode" aria-label="Background"><option value="theme">Theme default</option><option value="image">Picture</option><option value="posters">Server posters</option><option value="gradient">Two colours</option></select></label>
                <label v-if="form.bg_mode === 'image'">Picture<select v-model="form.bg_image" aria-label="Picture" required><option value="">Choose a picture</option><option v-for="image in pictures" :key="image.key" :value="image.key">{{ image.name }}</option></select></label>
                <div v-if="form.bg_mode === 'gradient'" class="form-grid">
                    <label>From colour<input v-model.trim="form.bg_from" maxlength="7" pattern="#[0-9a-fA-F]{6}" required></label>
                    <label>To colour<input v-model.trim="form.bg_to" maxlength="7" pattern="#[0-9a-fA-F]{6}" required></label>
                </div>
                <label class="checkbox-label"><input v-model="form.bg_everywhere" type="checkbox"> Also use this background on invitations, applications and the waiting list</label>
            </section>
            <section class="surface section settings-form wide-setting">
                <h2>Custom CSS</h2>
                <label>Stylesheet<textarea v-model="form.custom_css" rows="8" maxlength="20000"></textarea></label>
            </section>
            <ul v-if="form.hasErrors" class="errors wide-setting" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
            <div class="wide-setting"><button type="submit" class="button primary" :disabled="form.processing">Save appearance</button></div>
        </form>
        <section class="surface section">
            <h2>Logo and app icon</h2>
            <div class="form-grid asset-grid">
                <form v-for="asset in ['logo','icon']" :key="asset" class="settings-form" @submit.prevent="upload(asset, $event)">
                    <h3>{{ asset === 'logo' ? 'Logo' : 'App icon' }}</h3>
                    <img v-if="asset === 'logo' ? logo : icon" :src="asset === 'logo' ? logo : icon" :alt="'Current ' + asset">
                    <label>{{ asset === 'logo' ? 'Logo file' : 'Icon file' }}<input name="file" type="file" accept="image/png,image/jpeg,image/webp" required></label>
                    <p class="muted">{{ asset === 'logo' ? 'PNG, JPEG or WebP up to 300 KB.' : 'PNG, JPEG or WebP up to 2 MB. At least 192 × 192 pixels.' }}</p>
                    <p v-if="uploads[asset].errors.file" class="errors" role="alert">{{ uploads[asset].errors.file }}</p>
                    <div class="row-actions">
                        <button class="button secondary" :disabled="uploads[asset].processing">Upload {{ asset }}</button>
                        <button v-if="asset === 'logo' ? logo : icon" class="button secondary" type="button" :disabled="removal.processing" @click="remove(asset)">Remove {{ asset }}</button>
                    </div>
                </form>
            </div>
        </section>
    </AppShell>
</template>

<style scoped>
.appearance-layout { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: 1rem; }
.appearance-layout > .settings-form { max-width: none; align-content: start; }
.wide-setting { grid-column: 1 / -1; }
.accent-setting { grid-column: 1 / -1; display: grid; gap: .35rem; justify-items: start; }
.accent-input { display: grid; grid-template-columns: 2.75rem minmax(0, 10rem); gap: .5rem; }
.accent-input input[type="color"] { height: 100%; padding: .25rem; cursor: pointer; }
.asset-grid img { max-width: 100%; max-height: 5rem; object-fit: contain; justify-self: start; }
</style>
