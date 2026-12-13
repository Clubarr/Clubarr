<script setup>
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ThemePreview from './ThemePreview.vue';
import { t } from '../../support/i18n.js';
import { createStudioDraft, setStudioToken, importStudioDraft, exportStudioDraft, studioDefinitions, studioEffects, setStudioEffect, importStudioManifest } from '../../../theme/studio.js';

const props = defineProps({ savedDraft: String, savedDraftInvalid: Boolean, saveUrl: String, exportUrl: String, sources: { type: Array, default: () => [] }, exportErrors: { type: Object, default: () => ({}) }, settings: { type: Object, default: () => ({}) } });
function loadSaved() {
    try { return props.savedDraft ? importStudioDraft(props.savedDraft) : createStudioDraft(); }
    catch { return createStudioDraft(); }
}
const draft = ref(loadSaved());
const savedSnapshot = ref(exportStudioDraft(draft.value));
const form = useForm({ draft: '' });
const dirty = computed(() => exportStudioDraft(draft.value) !== savedSnapshot.value);
const mode = ref('light');
const transfer = ref('');
const sourceId = ref('');
const message = ref('');
const error = ref(false);
const groups = computed(() => [
    { label: t('Component design'), items: studioDefinitions.filter(item => item.group === 'component') },
    { label: t('Chart design'), items: studioDefinitions.filter(item => item.group === 'chart') },
    { label: t('Dashboard layout'), items: studioDefinitions.filter(item => item.group === 'layout') },
    { label: t('Palette and typography'), items: studioDefinitions.filter(item => item.group === 'palette') },
    { label: t('Buttons and geometry'), items: studioDefinitions.filter(item => item.group === 'geometry') },
]);
function change(name, value) {
    try {
        draft.value = setStudioToken(draft.value, mode.value, name, value);
        error.value = false;
        message.value = '';
    } catch {
        error.value = true;
        message.value = t('Invalid or unsupported V3 draft. No changes were made.');
    }
}
function changeEffect(name, value) {
    try {
        draft.value = setStudioEffect(draft.value, name, value);
        error.value = false;
        message.value = '';
    } catch {
        error.value = true;
        message.value = t('Invalid or unsupported V3 draft. No changes were made.');
    }
}
function reset() {
    draft.value = createStudioDraft();
    transfer.value = '';
    message.value = '';
    error.value = false;
}
function restoreSaved() {
    draft.value = loadSaved();
    savedSnapshot.value = exportStudioDraft(draft.value);
    form.clearErrors();
    error.value = false;
    message.value = '';
}
function saveDraft() {
    const submitted = exportStudioDraft(draft.value);
    form.draft = submitted;
    form.post(props.saveUrl, {
        preserveScroll: true,
        onSuccess: () => {
            savedSnapshot.value = submitted;
            error.value = false;
            message.value = t('Theme draft saved.');
        },
        onError: () => { error.value = true; message.value = ''; },
    });
}
function exportDraft() {
    transfer.value = exportStudioDraft(draft.value);
    error.value = false;
    message.value = t('Draft exported to the JSON field.');
}
function copySource() {
    try {
        const source = props.sources.find(item => item.id === sourceId.value);
        if (!source) return;
        draft.value = importStudioDraft(source.draft);
        error.value = false;
        message.value = t('Theme copied into the draft. No active theme was changed.');
    } catch {
        error.value = true;
        message.value = t('Invalid or unsupported V3 draft. No changes were made.');
    }
}
function importManifest() {
    try {
        draft.value = importStudioManifest(transfer.value);
        error.value = false;
        message.value = t('Theme copied into the draft. No active theme was changed.');
    } catch {
        error.value = true;
        message.value = t('Invalid or unsupported V3 draft. No changes were made.');
    }
}
function importDraft() {
    try {
        draft.value = importStudioDraft(transfer.value);
        error.value = false;
        message.value = t('Draft imported.');
    } catch {
        error.value = true;
        message.value = t('Invalid or unsupported V3 draft. No changes were made.');
    }
}
</script>

<template>
    <div class="studio-draft">
        <p class="cx-hint">{{ t('Edit and save a shared draft. Saving does not install or activate a theme.') }}</p>
        <p v-if="savedDraftInvalid" class="cx-error" role="alert">{{ t('Your saved theme draft is no longer valid and was not loaded. The editor shows a new draft; saving replaces the old one.') }}</p>
        <div v-if="sources.length" class="studio-controls">
            <label class="cx-field">{{ t('Copy a V3 theme') }}
                <select v-model="sourceId">
                    <option value="">{{ t('Choose a theme') }}</option>
                    <option v-for="source in sources" :key="source.id" :value="source.id">{{ source.name }} · {{ source.version }}</option>
                </select>
            </label>
            <div class="cx-actions"><button type="button" class="cx-btn" :disabled="!sourceId || form.processing" @click="copySource">{{ t('Replace current draft with theme') }}</button></div>
        </div>
        <div class="studio-controls">
            <label class="cx-field">{{ t('Colour mode') }}
                <select v-model="mode"><option value="light">{{ t('Light') }}</option><option value="dark">{{ t('Dark') }}</option></select>
            </label>
            <label class="cx-field">{{ t('Base theme') }}
                <select v-model="draft.base"><option value="classic">Classic</option><option value="foyer">Foyer</option><option value="streaming">Streaming</option><option value="midnight">Midnight</option></select>
            </label>
        </div>
        <details v-for="group in groups" :key="group.label">
            <summary>{{ group.label }}</summary>
            <div class="studio-controls">
                <label v-for="item in group.items" :key="item.name" class="cx-field">{{ item.name }}
                    <input v-if="item.kind === 'color'" type="text" maxlength="7" spellcheck="false" :placeholder="t('Inherit default')" :value="draft.tokens[mode][item.name] ?? ''" @change="change(item.name, $event.target.value)" />
                    <select v-else :value="draft.tokens[mode][item.name] ?? ''" @change="change(item.name, $event.target.value)">
                        <option value="">{{ t('Inherit default') }}</option>
                        <option v-if="draft.tokens[mode][item.name] && !item.values.includes(draft.tokens[mode][item.name])" :value="draft.tokens[mode][item.name]">{{ draft.tokens[mode][item.name] }}</option>
                        <option v-for="value in item.values" :key="value" :value="value">{{ value }}</option>
                    </select>
                </label>
            </div>
        </details>
        <details>
            <summary>{{ t('Theme effects') }}</summary>
            <p class="cx-hint">{{ t('Effects apply to both colour modes in the member and public theme. Admin and global accessibility preferences take priority.') }}</p>
            <div class="studio-controls">
                <label v-for="item in studioEffects" :key="item.name" class="cx-field">{{ item.name }}
                    <select :value="draft.effects?.[item.name] ?? ''" @change="changeEffect(item.name, $event.target.value)">
                        <option value="">{{ t('Inherit default') }}</option>
                        <option v-for="value in item.values" :key="value" :value="value">{{ value }}</option>
                    </select>
                </label>
            </div>
        </details>
        <ThemePreview :theme="draft" :name="t('Theme Studio draft')" :fixed-mode="mode" :settings="settings" preview-only />
        <label class="cx-field">{{ t('Theme draft or plugin manifest JSON') }}<textarea v-model="transfer" maxlength="32768" spellcheck="false"></textarea></label>
        <div class="cx-actions">
            <button type="button" class="cx-btn" @click="exportDraft">{{ t('Export draft') }}</button>
            <button type="button" class="cx-btn" @click="importDraft">{{ t('Import draft') }}</button>
            <button type="button" class="cx-btn" :disabled="form.processing" @click="importManifest">{{ t('Import V3 plugin manifest') }}</button>
            <button type="button" class="cx-btn" :disabled="form.processing" @click="reset">{{ t('Reset draft') }}</button>
            <button type="button" class="cx-btn" :disabled="form.processing || !dirty" @click="restoreSaved">{{ t('Restore saved draft') }}</button>
            <button type="button" class="cx-btn is-primary" :disabled="form.processing || (!dirty && !!savedDraft)" @click="saveDraft">{{ t('Save draft') }}</button>
        </div>
        <details v-if="exportUrl">
            <summary>{{ t('Export theme plugin') }}</summary>
            <p class="cx-hint">{{ t('Download the last saved draft as an unsigned theme ZIP. It is not installed or activated. Installing a package with an existing plugin ID may update that plugin.') }}</p>
            <p v-if="dirty || !savedDraft" class="cx-hint">{{ t('Save your current draft before downloading it.') }}</p>
            <form :action="exportUrl" method="get" class="studio-controls">
                <label class="cx-field">{{ t('Theme name') }}<input name="name" required maxlength="80" /></label>
                <label class="cx-field">{{ t('Theme slug (studio namespace)') }}<input name="slug" required minlength="2" maxlength="41" pattern="[a-z0-9][a-z0-9\-]{1,40}" /></label>
                <label class="cx-field">{{ t('Version') }}<input name="version" value="1.0.0" required maxlength="50" /></label>
                <div class="cx-actions"><button type="submit" class="cx-btn" :disabled="dirty || !savedDraft || form.processing">{{ t('Download theme ZIP') }}</button></div>
            </form>
        </details>
        <p v-if="exportErrors.export || exportErrors.slug || exportErrors.name || exportErrors.version" class="cx-error" role="alert">{{ exportErrors.export || exportErrors.slug || exportErrors.name || exportErrors.version }}</p>
        <p v-if="form.errors.draft" class="cx-error" role="alert">{{ form.errors.draft }}</p>
        <p v-if="message" :class="error ? 'cx-error' : 'cx-hint'" role="status">{{ message }}</p>
    </div>
</template>

<style scoped src="../../../theme/components/admin/ThemeStudioDraft.css"></style>
