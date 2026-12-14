<script setup>
import { computed } from 'vue';
import { t } from '../../support/i18n.js';
import { visualPreset } from '../../../theme/visual-effects.js';
import { selectSeason } from '../../support/seasonsStudio.js';
import VisualEffectsPreview from './VisualEffectsPreview.vue';

const props = defineProps({ values: Object, fields: Array, errors: Object, processing: Boolean, dirty: Boolean, enabled: Boolean });
const emit = defineEmits(['change', 'save', 'reset']);
const set = (key, value) => emit('change', key, value);
function chooseSeason(key) {
    const next = selectSeason(props.values, key);
    set('preset', next.preset);
    set('mode', next.mode);
}
const seasons = [
    { key: 'christmas', label: 'Christmas', detail: 'Snow and festive lights', symbol: '❄' },
    { key: 'new-year', label: 'New Year', detail: 'Fireworks and confetti', symbol: '✦' },
    { key: 'halloween', label: 'Halloween', detail: 'Bats and mysterious light', symbol: '☾' },
    { key: 'spring', label: 'Spring', detail: 'Floating flower petals', symbol: '✿' },
    { key: 'easter', label: 'Easter', detail: 'Pastel eggs and lights', symbol: '◉' },
    { key: 'summer', label: 'Summer', detail: 'Warm sunlight and sparkles', symbol: '☀' },
    { key: 'autumn', label: 'Autumn', detail: 'Drifting golden leaves', symbol: '❧' },
    { key: 'valentine', label: 'Valentine’s Day', detail: 'Hearts and romantic glow', symbol: '♥' },
];
const modes = [{ key: 'auto', label: 'Automatic' }, { key: 'manual', label: 'Manual' }, { key: 'off', label: 'Off' }];
const intensities = [{ key: 'subtle', label: 'Subtle' }, { key: 'celebration', label: 'Celebration' }, { key: 'extreme', label: 'Extreme' }];
const sliders = [{ key: 'density', label: 'Particle density', min: 10 }, { key: 'speed', label: 'Animation speed', min: 10 }, { key: 'glow', label: 'Lighting and glow', min: 0 }, { key: 'depth', label: 'Visual depth', min: 0 }];
const toggles = [{ key: 'public', label: 'Public pages' }, { key: 'member', label: 'Member portal' }, { key: 'admin', label: 'Admin portal' }];
const details = [{ key: 'decorations', label: 'Animated decorations' }, { key: 'wind', label: 'Dynamic wind' }];
const fieldExists = key => props.fields.some(f => f.name === key);
const chosen = computed(() => seasons.find(s => s.key === props.values.preset) ?? seasons[0]);
const paletteChoices = [{ key: 'seasonal', label: 'Seasonal colors' }, { key: 'theme', label: 'Theme colors' }, { key: 'custom', label: 'Custom colors' }];
const defaultColors = computed(() => visualPreset(chosen.value.key).colors);
function choosePalette(value) {
    if (value === 'custom') {
        if (!props.values.color_primary) set('color_primary', defaultColors.value[0]);
        if (!props.values.color_secondary) set('color_secondary', defaultColors.value[1]);
    }
    set('palette', value);
}
</script>

<template>
    <form class="seasons-studio" @submit.prevent="emit('save')">
        <header class="seasons-hero">
            <div class="seasons-intro">
                <p class="seasons-kicker">{{ t('SEASONS STUDIO') }}</p>
                <h2>{{ t('Make every season special') }}</h2>
                <p>{{ t('Choose your atmosphere, tune the effects and preview the experience before saving.') }}</p>
                <span class="seasons-status">{{ enabled ? t('Plugin enabled') : t('Plugin disabled') }}</span>
            </div>
            <div class="seasons-preview">
                <VisualEffectsPreview :settings="values" :auto-play="true" :title="t(chosen.label)" />
            </div>
        </header>
        <section class="seasons-section">
            <div class="seasons-heading"><h3>{{ t('Activation mode') }}</h3><p>{{ t('Use the calendar, pick a season manually, or turn the effects off.') }}</p></div>
            <div class="seasons-choice" role="group" :aria-label="t('Activation mode')">
                <button v-for="mode in modes" :key="mode.key" type="button" :aria-pressed="values.mode === mode.key" @click="set('mode', mode.key)">{{ t(mode.label) }}</button>
            </div>
            <p v-if="values.mode !== 'manual'" class="cx-hint">{{ t('Selecting a season switches to Manual. Save to apply it to the portal.') }}</p>
        </section>
        <section class="seasons-section">
            <div class="seasons-heading"><h3>{{ t('Season collection') }}</h3><p>{{ t('Eight different atmospheres. One shared theme.') }}</p></div>
            <div class="seasons-collection" role="group" :aria-label="t('Season collection')">
                <button v-for="season in seasons" :key="season.key" type="button" class="season-tile" :data-season="season.key" :aria-pressed="values.preset === season.key" @click="chooseSeason(season.key)">
                    <span class="season-symbol" aria-hidden="true">{{ season.symbol }}</span>
                    <span class="season-name">{{ t(season.label) }}</span>
                    <span class="season-detail">{{ t(season.detail) }}</span>
                    <span v-if="values.preset === season.key" class="season-selected">{{ t('Selected') }}</span>
                </button>
            </div>
        </section>
        <div class="seasons-columns">
            <section class="seasons-section">
                <div class="seasons-heading"><h3>{{ t('Effect intensity') }}</h3><p>{{ t('From gentle atmosphere to a full celebration.') }}</p></div>
                <div class="seasons-choice" role="group" :aria-label="t('Effect intensity')">
                    <button v-for="level in intensities" :key="level.key" type="button" :aria-pressed="values.intensity === level.key" @click="set('intensity', level.key)">{{ t(level.label) }}</button>
                </div>
                <label v-for="slider in sliders.filter(s => fieldExists(s.key))" :key="slider.key" class="seasons-slider">
                    <span>{{ t(slider.label) }}</span><output>{{ values[slider.key] }}%</output>
                    <input type="range" :min="slider.min" max="100" step="1" :value="values[slider.key]" @input="set(slider.key, Number($event.target.value))">
                </label>
            </section>
            <section class="seasons-section">
                <div class="seasons-heading"><h3>{{ t('Display and motion') }}</h3><p>{{ t('Choose where the atmosphere appears. Members can always opt out.') }}</p></div>
                <label v-for="item in toggles.filter(s => fieldExists(s.key))" :key="item.key" class="seasons-switch">
                    <span>{{ t(item.label) }}</span><input type="checkbox" :checked="values[item.key] === 'yes'" @change="set(item.key, $event.target.checked ? 'yes' : 'no')">
                </label>
                <div class="seasons-rule"></div>
                <template v-if="fieldExists('palette')">
                    <label class="cx-field">{{ t('Effect colors') }}
                        <select :value="values.palette" @change="choosePalette($event.target.value)">
                            <option v-for="choice in paletteChoices" :key="choice.key" :value="choice.key">{{ t(choice.label) }}</option>
                        </select>
                    </label>
                    <template v-if="values.palette === 'custom'">
                        <label class="cx-field">{{ t('Primary effect color') }}<input type="color" :value="values.color_primary || defaultColors[0]" @input="set('color_primary', $event.target.value)"></label>
                        <label class="cx-field">{{ t('Secondary effect color') }}<input type="color" :value="values.color_secondary || defaultColors[1]" @input="set('color_secondary', $event.target.value)"></label>
                    </template>
                    <p class="cx-hint">{{ t('These colors only change the visual effects, not your active theme.') }}</p>
                </template>
                <label v-for="item in details.filter(s => fieldExists(s.key))" :key="item.key" class="seasons-switch">
                    <span>{{ t(item.label) }}</span><input type="checkbox" :checked="values[item.key] === 'yes'" @change="set(item.key, $event.target.checked ? 'yes' : 'no')">
                </label>
            </section>
        </div>
        <details class="seasons-section seasons-calendar">
            <summary>{{ t('Advanced calendar settings') }}</summary>
            <p class="cx-hint">{{ t('Automatic mode uses the built-in seasonal calendar unless you supply custom dates.') }}</p>
            <label class="cx-field">{{ t('Time zone') }}<input type="text" :value="values.timezone" placeholder="Europe/Copenhagen" @input="set('timezone', $event.target.value)"></label>
            <label v-if="fieldExists('schedule')" class="cx-field">{{ t('Custom schedule') }}
                <textarea :value="values.schedule" @input="set('schedule', $event.target.value)" />
                <small>{{ fields.find(f => f.name === 'schedule')?.help }}</small>
            </label>
        </details>
        <div v-if="Object.keys(errors ?? {}).length" class="cx-notice is-fail" role="alert">
            <p v-for="(error, key) in errors" :key="key">{{ error }}</p>
        </div>
        <footer class="seasons-save">
            <span class="cx-hint">{{ dirty ? t('Unsaved changes') : t('Settings saved') }}</span>
            <div class="cx-actions">
                <button type="button" class="cx-btn" :disabled="processing || !dirty" @click="emit('reset')">{{ t('Reset unsaved changes') }}</button>
                <button class="cx-btn is-primary" :disabled="processing || !dirty">{{ t('Save settings') }}</button>
            </div>
        </footer>
    </form>
</template>

<style scoped src="../../../theme/components/admin/SeasonsStudio.css"></style>
