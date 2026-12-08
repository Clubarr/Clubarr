<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import SettingsActions from '../components/admin/SettingsActions.vue';
import AdminWebsiteNav from '../components/AdminWebsiteNav.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, sections: Array, settings: Object, themes: Object,
    fonts: Array, pictures: Array, logo: String, icon: String, saveUrl: String, assetUrls: Object });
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
        <PageHeader eyebrow="Website" title="Appearance" description="Manage the site theme, backgrounds and brand assets." />
        <AdminWebsiteNav :sections="sections" :current="current" />
        <Notice />
        <form class="cx-settings-layout" @submit.prevent="save">
            <Panel title="Theme">
                <div class="cx-settings-fields">
                    <div class="cx-form-grid">
                        <label class="cx-field">Theme<select v-model="form.theme" aria-label="Theme" required><option v-for="(label, value) in themes" :key="value" :value="value">{{ label }}</option></select></label>
                        <label class="cx-field">Font<select v-model="form.font" aria-label="Font"><option value="">Theme default</option><option v-for="font in fonts" :key="font">{{ font }}</option></select></label>
                        <div class="accent-setting">
                            <label class="cx-field" for="accent-code">Accent colour</label>
                            <div class="accent-input">
                                <input type="color" :value="accent" aria-label="Pick accent colour" @input="form.brand_color = $event.target.value">
                                <input id="accent-code" v-model.trim="form.brand_color" :placeholder="themeAccents[form.theme]" maxlength="7" pattern="#[0-9a-fA-F]{6}">
                            </div>
                            <button v-if="form.brand_color" class="cx-btn" type="button" @click="form.brand_color = ''">Use theme colour</button>
                        </div>
                    </div>
                    <label class="cx-check"><input v-model="form.animations" type="checkbox"> Enable animations</label>
                </div>
            </Panel>
            <Panel title="Public page background">
                <div class="cx-settings-fields">
                    <label class="cx-field">Background<select v-model="form.bg_mode" aria-label="Background"><option value="theme">Theme default</option><option value="image">Picture</option><option value="posters">Server posters</option><option value="gradient">Two colours</option></select></label>
                    <label class="cx-field" v-if="form.bg_mode === 'image'">Picture<select v-model="form.bg_image" aria-label="Picture" required><option value="">Choose a picture</option><option v-for="image in pictures" :key="image.key" :value="image.key">{{ image.name }}</option></select></label>
                    <div v-if="form.bg_mode === 'gradient'" class="cx-form-grid">
                        <label class="cx-field">From colour<input v-model.trim="form.bg_from" maxlength="7" pattern="#[0-9a-fA-F]{6}" required></label>
                        <label class="cx-field">To colour<input v-model.trim="form.bg_to" maxlength="7" pattern="#[0-9a-fA-F]{6}" required></label>
                    </div>
                    <label class="cx-check"><input v-model="form.bg_everywhere" type="checkbox"> Also use this background on invitations, applications and the waiting list</label>
                </div>
            </Panel>
            <Panel title="Custom CSS" class="cx-settings-wide">
                <div class="cx-settings-fields">
                    <label class="cx-field">Stylesheet<textarea v-model="form.custom_css" rows="8" maxlength="20000"></textarea></label>
                </div>
            </Panel>
            <SettingsActions label="Save appearance" :processing="form.processing" :errors="form.errors" />
        </form>
        <Panel title="Logo and app icon">
            <div class="cx-form-grid asset-grid">
                <form v-for="asset in ['logo','icon']" :key="asset" class="cx-settings-fields" @submit.prevent="upload(asset, $event)">
                    <h3>{{ asset === 'logo' ? 'Logo' : 'App icon' }}</h3>
                    <img v-if="asset === 'logo' ? logo : icon" :src="asset === 'logo' ? logo : icon" :alt="'Current ' + asset">
                    <label class="cx-field">{{ asset === 'logo' ? 'Logo file' : 'Icon file' }}<input name="file" type="file" accept="image/png,image/jpeg,image/webp" required></label>
                    <p class="cx-hint">{{ asset === 'logo' ? 'PNG, JPEG or WebP up to 300 KB.' : 'PNG, JPEG or WebP up to 2 MB. At least 192 × 192 pixels.' }}</p>
                    <p v-if="uploads[asset].errors.file" class="cx-error" role="alert">{{ uploads[asset].errors.file }}</p>
                    <div class="cx-actions">
                        <button class="cx-btn" :disabled="uploads[asset].processing">Upload {{ asset }}</button>
                        <button v-if="asset === 'logo' ? logo : icon" class="cx-btn" type="button" :disabled="removal.processing" @click="remove(asset)">Remove {{ asset }}</button>
                    </div>
                </form>
            </div>
        </Panel>
    </AppShell>
</template>

<style scoped>
.accent-setting { grid-column: 1 / -1; display: grid; gap: .35rem; justify-items: start; }
.accent-input { display: grid; grid-template-columns: 2.75rem minmax(0, 10rem); gap: .5rem; }
.accent-input input[type="color"] { height: 100%; padding: .25rem; cursor: pointer; }
.asset-grid img { max-width: 100%; max-height: 5rem; object-fit: contain; justify-self: start; }
</style>
