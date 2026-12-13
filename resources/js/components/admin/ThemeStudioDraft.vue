<script setup>
import { ref, computed } from 'vue';
import ThemePreview from './ThemePreview.vue';
import { t } from '../../support/i18n.js';
import { createStudioDraft, setStudioToken, importStudioDraft, exportStudioDraft, studioDefinitions } from '../../../theme/studio.js';

const draft = ref(createStudioDraft());
const mode = ref('light');
const transfer = ref('');
const message = ref('');
const error = ref(false);
const groups = computed(() => [
    { label: t('Component design'), items: studioDefinitions.filter(item => !item.name.startsWith('chart-') && !item.name.startsWith('layout-')) },
    { label: t('Chart design'), items: studioDefinitions.filter(item => item.name.startsWith('chart-')) },
    { label: t('Dashboard layout'), items: studioDefinitions.filter(item => item.name.startsWith('layout-')) },
]);
function change(name, value) {
    draft.value = setStudioToken(draft.value, mode.value, name, value);
    message.value = '';
}
function reset() {
    draft.value = createStudioDraft();
    transfer.value = '';
    message.value = '';
    error.value = false;
}
function exportDraft() {
    transfer.value = exportStudioDraft(draft.value);
    error.value = false;
    message.value = t('Draft exported to the JSON field.');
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
        <p class="cx-hint">{{ t('Edit a temporary theme draft. Nothing is installed, activated or saved.') }}</p>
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
                    <select :value="draft.tokens[mode][item.name] ?? ''" @change="change(item.name, $event.target.value)">
                        <option value="">{{ t('Inherit default') }}</option>
                        <option v-for="value in item.values" :key="value" :value="value">{{ value }}</option>
                    </select>
                </label>
            </div>
        </details>
        <ThemePreview :theme="draft" :name="t('Theme Studio draft')" :fixed-mode="mode" preview-only />
        <label class="cx-field">{{ t('Theme draft JSON') }}<textarea v-model="transfer" maxlength="32768" spellcheck="false"></textarea></label>
        <div class="cx-actions">
            <button type="button" class="cx-btn" @click="exportDraft">{{ t('Export draft') }}</button>
            <button type="button" class="cx-btn" @click="importDraft">{{ t('Import draft') }}</button>
            <button type="button" class="cx-btn" @click="reset">{{ t('Reset draft') }}</button>
        </div>
        <p v-if="message" :class="error ? 'cx-error' : 'cx-hint'" role="status">{{ message }}</p>
    </div>
</template>

<style scoped src="../../../theme/components/admin/ThemeStudioDraft.css"></style>
